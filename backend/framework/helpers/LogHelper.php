<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class LogHelper implements OgAware {
  use OgAwareTrait;

  private const LEVELS = ['debug' => 0, 'info' => 1, 'warning' => 2, 'error' => 3];

  private ?array $cfg = null;

  private bool $writing = false;

  public function debug(string $msg, array $ctx = [], array $meta = []): void   { $this->write('debug', $msg, $ctx, $meta); }
  public function info(string $msg, array $ctx = [], array $meta = []): void    { $this->write('info', $msg, $ctx, $meta); }
  public function warning(string $msg, array $ctx = [], array $meta = []): void { $this->write('warning', $msg, $ctx, $meta); }
  public function error(string $msg, array $ctx = [], array $meta = []): void   { $this->write('error', $msg, $ctx, $meta); }

  public function exception(\Throwable $e, array $meta = []): void {
    $this->write('error', $e->getMessage(), [
      'type'  => $e::class,
      'file'  => $e->getFile() . ':' . $e->getLine(),
      'trace' => $e->getTraceAsString(),
    ], $meta);
  }

  public function recent(int $limit = 50, array $filter = []): array {
    $base = $this->og->storage('logs');
    if (!is_dir($base)) {
      return [];
    }
    $cols = $this->config()['columns'];

    $files = [];
    $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
      if ($f->isFile() && str_ends_with($f->getFilename(), '.log')) {
        $files[] = $f->getPathname();
      }
    }
    usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));

    $level  = isset($filter['level']) ? strtoupper((string) $filter['level']) : null;
    $module = $filter['module'] ?? null;
    $layer  = $filter['layer'] ?? null;
    $out = [];

    foreach ($files as $file) {
      $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
      for ($i = count($lines) - 1; $i >= 0; $i--) {
        $parts = array_pad(explode("\t", $lines[$i], count($cols)), count($cols), '');
        $entry = array_combine($cols, $parts);
        if ($level !== null && strtoupper($entry['level'] ?? '') !== $level) {
          continue;
        }
        if ($module !== null && ($entry['module'] ?? '') !== $module) {
          continue;
        }
        if ($layer !== null && ($entry['layer'] ?? '') !== $layer) {
          continue;
        }
        $out[] = $entry;
        if (count($out) >= $limit) {
          return $out;
        }
      }
    }
    return $out;
  }

  public function parse(array $lines, int $limit = 50, array $filter = []): array {
    $cols   = $this->config()['columns'];
    $level  = isset($filter['level']) ? strtoupper((string) $filter['level']) : null;
    $module = $filter['module'] ?? null;
    $layer  = $filter['layer'] ?? null;
    $out    = [];

    for ($i = count($lines) - 1; $i >= 0; $i--) {
      if ($limit <= 0) {
        break;
      }
      if (trim((string) $lines[$i]) === '') {
        continue;
      }
      $parts = array_pad(explode("\t", (string) $lines[$i], count($cols)), count($cols), '');
      $entry = array_combine($cols, $parts);

      if ($level !== null && strtoupper($entry['level'] ?? '') !== $level) {
        continue;
      }
      if ($module !== null && ($entry['module'] ?? '') !== $module) {
        continue;
      }
      if ($layer !== null && ($entry['layer'] ?? '') !== $layer) {
        continue;
      }

      $out[] = $entry;
      if (count($out) >= $limit) {
        break;
      }
    }
    return $out;
  }

  private function write(string $level, string $msg, array $ctx, array $meta): void {
    if ($this->writing) {
      return;
    }
    $cfg = $this->config();

    if (!$cfg['enabled']) {
      return;
    }
    if ((self::LEVELS[$level] ?? 0) < (self::LEVELS[$cfg['level']] ?? 0)) {
      return;
    }
    if (self::lowMemory()) {
      return;
    }

    $this->writing = true;
    try {
      $line = $this->format($level, $msg, $ctx, $meta, $cfg);
      $file = $this->resolveFile($cfg);

      $dir = dirname($file);
      if (!is_dir($dir)) {
        wp_mkdir_p($dir);
      }
      $file = $this->rotate($file, $cfg);

      file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    } finally {
      $this->writing = false;
    }
  }

  private function format(string $level, string $msg, array $ctx, array $meta, array $cfg): string {
    $t = microtime(true);
    $time = gmdate('Y-m-d H:i:s', (int) $t) . '.' . substr(sprintf('%06d', ($t - floor($t)) * 1e6), 0, 3);

    [$file, $lineNo] = self::caller();

    $data = [
      'time'    => $time,
      'level'   => strtoupper($level),
      'layer'   => $meta['layer'] ?? 'app',
      'module'  => $meta['module'] ?? '-',
      'message' => $msg,
      'context' => $ctx ? self::encodeContext($ctx) : '-',
      'source'  => "{$file}:{$lineNo}",
    ];

    $sep = "\t";
    $parts = [];
    foreach ($cfg['columns'] as $col) {
      $parts[] = str_replace(["\t", "\n", "\r"], ' ', (string) ($data[$col] ?? '-'));
    }
    return implode($sep, $parts) . "\n";
  }

  private static function encodeContext(array $ctx): string {
    $json = @json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || strlen($json) > 10000) {
      $slim = [];
      foreach ($ctx as $k => $v) {
        $slim[$k] = match (true) {
          is_array($v)  => '[array:' . count($v) . ']',
          is_object($v) => '[object:' . $v::class . ']',
          is_string($v) && strlen($v) > 200 => substr($v, 0, 200) . '…',
          default       => $v,
        };
      }
      $json = json_encode($slim, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    return $json;
  }

  private function resolveFile(array $cfg): string {
    $base = $this->og->storage('logs');
    return match ($cfg['rotation']) {
      'single'  => "{$base}/app.log",
      'monthly' => $base . '/' . gmdate('Y/m') . '/app.log',
      default   => $base . '/' . gmdate('Y/m/d') . '/app.log',
    };
  }

  private function rotate(string $file, array $cfg): string {
    $max = (int) $cfg['max_size'];
    if ($max <= 0 || !is_file($file) || filesize($file) < $max) {
      return $file;
    }
    $n = 1;
    $rotated = preg_replace('/\.log$/', ".{$n}.log", $file);
    while (is_file($rotated)) {
      $n++;
      $rotated = preg_replace('/\.log$/', ".{$n}.log", $file);
    }
    @rename($file, $rotated); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- log rotation in the plugin storage dir; WP has no rename API outside WP_Filesystem.
    return $file;
  }

  private function config(): array {
    if ($this->cfg === null) {
      $this->cfg = $this->og->config('log');
    }
    return $this->cfg;
  }

  private static function caller(): array {
    $skip = ['LogHelper.php', 'facades.php'];
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 15) as $frame) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- names the calling file in our own log line; nothing is printed.
      $file = $frame['file'] ?? '';
      if ($file !== '' && !in_array(basename($file), $skip, true)) {
        return [basename($file), $frame['line'] ?? 0];
      }
    }
    return ['unknown', 0];
  }

  private static function lowMemory(): bool {
    $limit = ini_get('memory_limit');
    if ($limit === '-1' || $limit === false) {
      return false;
    }
    $bytes = (int) $limit;
    $unit = strtolower(substr(trim($limit), -1));
    $bytes *= match ($unit) { 'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1 };
    return ($bytes - memory_get_usage(true)) < 52428800;
  }
}

