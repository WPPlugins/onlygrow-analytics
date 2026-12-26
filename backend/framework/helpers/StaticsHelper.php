<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class StaticsHelper implements OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework', 'module' => 'statics'];

  private ?array $types = null;

  private array $locked = [];

  public function get(string $type, int|string $id): ?array {
    return $this->og->cache->ram()->remember("static.$type.$id", function () use ($type, $id) {
      $doc = $this->read($type, $id);
      return $doc ?? $this->rebuild($type, $id);
    });
  }

  public function peek(string $type, int|string $id): ?array {
    $cached = $this->og->cache->ram()->get("static.$type.$id");
    if (is_array($cached)) {
      return $cached;
    }
    return $this->read($type, $id);
  }

  public function rebuild(string $type, int|string $id): ?array {
    $def = $this->types()[$type] ?? null;
    if (!$def) {
      $this->og->log->warning('Tipo de estático no declarado', ['type' => $type], self::LOG);
      return null;
    }

    $doc = $this->run($def['build'], $id);

    if (!is_array($doc)) {
      $this->delete($type, $id);
      return null;
    }

    $this->write($type, $id, $doc);
    $this->og->cache->ram()->set("static.$type.$id", $doc);

    return $doc;
  }

  public function update(string $type, int|string $id, callable $fn): ?array {
    $file = $this->file($type, $id);
    if (!$this->ensureDir($file)) {
      return null;
    }

    $lockKey = "$type/$id";
    if (isset($this->locked[$lockKey])) {
      $doc = $fn($this->get($type, $id) ?? []);
      if (!is_array($doc)) {
        return null;
      }
      $this->write($type, $id, $doc);
      $this->og->cache->ram()->set("static.$type.$id", $doc);
      return $doc;
    }

    $lock = @fopen($file . '.lock', 'c'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- lock file for flock(); WP_Filesystem has no file locking.
    if ($lock === false) {
      $this->og->log->error('No se pudo abrir el cerrojo del estático', [
        'type' => $type, 'id' => $id,
      ], self::LOG);
      return null;
    }

    try {
      flock($lock, LOCK_EX);
      $this->locked[$lockKey] = true;

      $this->og->cache->ram()->forget("static.$type.$id");
      $doc = $this->get($type, $id);
      if ($doc === null) {
        return null;
      }

      $doc = $fn($doc);
      if (!is_array($doc)) {
        return null;
      }

      $this->write($type, $id, $doc);
      $this->og->cache->ram()->set("static.$type.$id", $doc);
      return $doc;

    } finally {
      unset($this->locked[$lockKey]);
      flock($lock, LOCK_UN);
      fclose($lock); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- releasing the flock() lock handle.
    }
  }

  public function forget(string $type, int|string $id): bool {
    $this->og->cache->ram()->forget("static.$type.$id");
    return $this->delete($type, $id);
  }

  public function forgetAll(string $type): int {
    $dir = $this->og->storage('statics/' . preg_replace('/[^a-z0-9_-]/i', '', $type));
    $n   = 0;

    foreach ([$dir . '/*.json', $dir . '/*/*.json'] as $pattern) {
      foreach ((array) @glob($pattern) as $file) {
        $key = $this->keyOf($dir, (string) $file);
        if ($key !== '' && $this->forget($type, $key)) {
          $n++;
        }
      }
    }
    return $n;
  }

  private function keyOf(string $dir, string $file): string {
    $rel = ltrim(str_replace('\\', '/', substr($file, strlen($dir))), '/');
    return preg_replace('/\.json$/', '', $rel);
  }

  public function purgeExpired(?string $ext = null): array {
    $out = [];

    foreach ($this->types() as $type => $def) {
      $days = (int) ($def['purge_days'] ?? 0);
      if ($days <= 0) {
        continue;
      }
      if ($ext !== null && (string) ($def['ext'] ?? '') !== $ext) {
        continue;
      }

      $dir     = $this->og->storage('statics/' . preg_replace('/[^a-z0-9_-]/i', '', $type));
      $cutoff  = time() - $days * 86400;
      $deleted = 0;

      foreach ([$dir . '/*/*.json*', $dir . '/*.json*'] as $pattern) {
        foreach ((array) @glob($pattern) as $file) {
          if ((int) @filemtime((string) $file) < $cutoff && wp_delete_file((string) $file)) {
            $deleted++;
          }
        }
      }

      foreach ((array) @glob($dir . '/*', GLOB_ONLYDIR) as $sub) {
        if (!(array) @glob($sub . '/*')) {
          @rmdir((string) $sub); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removing an empty cache subfolder in the plugin storage dir.
        }
      }

      $out[$type] = ['days' => $days, 'deleted' => $deleted];
    }

    if ($out) {
      $this->og->log->info('Documentos estáticos purgados', $out, self::LOG);
    }
    return $out;
  }

  public function rebuildAll(string $type): array {
    $def = $this->types()[$type] ?? null;
    if (!$def || empty($def['ids'])) {
      return ['ok' => false, 'reason' => 'tipo_sin_listado', 'type' => $type];
    }

    $ids  = $this->run($def['ids']);
    $ok   = 0;
    $nulo = 0;

    foreach ((array) $ids as $id) {
      $this->rebuild($type, $id) === null ? $nulo++ : $ok++;
    }

    $this->og->log->info('Estáticos regenerados', [
      'type' => $type, 'ok' => $ok, 'descartados' => $nulo,
    ], self::LOG);

    return ['ok' => true, 'type' => $type, 'rebuilt' => $ok, 'dropped' => $nulo];
  }

  public function rebuildEverything(): array {
    $out = [];
    foreach ($this->types() as $type => $def) {
      if (!empty($def['ids'])) {
        $out[$type] = $this->rebuildAll($type);
      }
    }
    return $out;
  }

  public function types(): array {
    if ($this->types !== null) {
      return $this->types;
    }

    $fuentes = [
      ['file' => Og::framework('statics.php'),          'ext' => ''],
      ['file' => $this->og->middleDir('statics.php'),   'ext' => ''],
    ];
    foreach ($this->og->activeExtensions() as $ext) {
      $fuentes[] = ['file' => $this->og->appDir("extensions/{$ext}/statics.php"), 'ext' => $ext];
    }

    $out = [];
    foreach ($fuentes as $fuente) {
      if (!is_file($fuente['file'])) {
        continue;
      }
      foreach ((array) require $fuente['file'] as $type => $def) {
        if (is_array($def) && !empty($def['build'])) {
          $out[$type] = $def + ['ttl' => null, 'ids' => null, 'ext' => $fuente['ext']];
        }
      }
    }

    return $this->types = $out;
  }

  private function read(string $type, int|string $id): ?array {
    $file = $this->file($type, $id);
    if (!is_file($file)) {
      return null;
    }

    $ttl = $this->types()[$type]['ttl'] ?? null;
    if ($ttl && (time() - (int) @filemtime($file)) >= (int) $ttl) {
      return null;
    }

    $raw = @file_get_contents($file);
    $doc = $raw !== false ? json_decode($raw, true) : null;

    if (is_array($doc)) {
      return $doc;
    }

    $this->og->log->warning('Documento estático ilegible: se reconstruye', [
      'type'  => $type,
      'id'    => $id,
      'bytes' => $raw === false ? null : strlen($raw),
      'json'  => json_last_error_msg(),
    ], self::LOG);

    return null;
  }

  private function write(string $type, int|string $id, array $doc): bool {
    $file = $this->file($type, $id);
    if (!$this->ensureDir($file)) {
      return false;
    }

    $tmp = $file . '.' . getmypid() . '.tmp';
    $ok  = @file_put_contents($tmp, json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) !== false
        && @rename($tmp, $file); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic write (temp file + rename) in the plugin storage dir.

    if (!$ok) {
      wp_delete_file($tmp);
      $this->og->log->error('No se pudo escribir el estático', ['type' => $type, 'id' => $id], self::LOG);
    }
    return $ok;
  }

  private function run(string $target, mixed ...$args): mixed {
    [$handler, $metodo] = str_contains($target, '@') ? explode('@', $target, 2) : [$target, 'handle'];

    try {
      return $this->og->handler($handler)->$metodo(...$args);
    } catch (\Throwable $e) {
      $this->og->log->error('El generador de un estático falló', [
        'target' => $target, 'error' => $e->getMessage(),
      ], self::LOG);
      return null;
    }
  }

  private function ensureDir(string $file): bool {
    $dir = dirname($file);
    if (wp_mkdir_p($dir)) {
      return true;
    }
    $this->og->log->error('No se pudo crear el directorio de estáticos', ['dir' => $dir], self::LOG);
    return false;
  }

  private function delete(string $type, int|string $id): bool {
    $file = $this->file($type, $id);
    $ok   = !is_file($file) || wp_delete_file($file);

    if (is_file($file . '.lock')) {
      wp_delete_file($file . '.lock');
    }
    return $ok;
  }

  private function file(string $type, int|string $id): string {
    $type = preg_replace('/[^a-z0-9_-]/i', '', $type);

    $parts = [];
    foreach (explode('/', (string) $id) as $segment) {
      $segment = preg_replace('/[^a-z0-9_-]/i', '', $segment);
      if ($segment !== '') {
        $parts[] = $segment;
      }
    }

    return $this->og->storage("statics/$type") . '/' . implode('/', $parts) . '.json';
  }
}

