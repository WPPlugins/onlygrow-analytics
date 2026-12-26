<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;
use OnlygrowAnalytics\App\Analytics\Helpers\SettingsHelper;

final class BotListHandler implements OgAware {
  use OgAwareTrait;

  public const FILE   = 'analytics/detect/bots.json';
  public const FORMAT = 1;
  private const STATE = 'analytics/detect/bots-state.json';
  private const MIN_BOTS = 100;
  private const CHUNK = 100;
  private const PREFIX = '(?:^|[^A-Z0-9_-]|[^A-Z0-9-]_|sprd-|MZ-)';

  private ?array $blocks = null;
  private array $memo = [];

  public function run(bool $force = false): array {
    $url = (string) $this->og->helper('analytics:settings')->get('bots_source');
    if ($url === '') {
      return ['ok' => false, 'error' => 'sin bots_source'];
    }
    $res = $this->og->http->to($url)->withHeaders(['User-Agent' => SettingsHelper::downloadAgent()])->timeout(30)->retry(1)->get();
    $raw = is_string($res['raw'] ?? null) ? $res['raw'] : (is_string($res['data'] ?? null) ? $res['data'] : '');
    if (str_starts_with($raw, "\x1f\x8b")) {
      $raw = (string) gzdecode($raw);
    }
    $doc   = json_decode($raw, true);
    $state = ['checked_at' => time(), 'source' => $url] + $this->state();
    $error = !$res['success'] ? (string) ($res['error'] ?? 'HTTP ' . $res['status']) : $this->invalid($doc);
    if ($error !== null) {
      $this->saveState(['error' => $error] + $state);
      $this->og->log->warning('bots: no se pudo poner al día la lista', ['url' => $url, 'error' => $error], ['module' => 'analytics-detect']);
      return ['ok' => false, 'error' => $error];
    }
    $version = (string) $doc['version'];
    $changed = ($state['version'] ?? '') !== $version || !$this->og->file->disk('storage')->exists(self::FILE);
    if ($changed) {
      $clean = ['v' => self::FORMAT, 'version' => $version, 'bots' => array_values(array_map(static fn ($b) => [(string) $b[0], (string) ($b[1] ?? '')], $doc['bots']))];
      $path  = $this->og->storage(self::FILE);
      $this->og->file->ensureDir(dirname($path));
      if (!$this->og->file->write($path, (string) json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) {
        $this->saveState(['error' => 'no se puede escribir ' . self::FILE] + $state);
        return ['ok' => false, 'error' => 'write'];
      }
      $state['changed_at'] = time();
      $this->blocks = null;
      $this->memo   = [];
    }
    $this->saveState(['error' => null, 'version' => $version, 'count' => count($doc['bots'])] + $state);
    return ['ok' => true, 'version' => $version, 'changed' => $changed];
  }

  public function match(string $ua): ?string {
    if ($ua === '') {
      return null;
    }
    $key = md5($ua);
    if (array_key_exists($key, $this->memo)) {
      return $this->memo[$key];
    }
    $name = null;
    foreach ($this->blocks() as [$combined, $items]) {
      if (@preg_match($combined, $ua) !== 1) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- validated on download; a pattern PCRE still rejects must not warn on every visit.
        continue;
      }
      foreach ($items as [$re, $label]) {
        if (@preg_match(self::wrap($re), $ua) === 1) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- same: skipped, never a warning per visit.
          $name = $label !== '' ? $label : 'Bot';
          break 2;
        }
      }
    }
    if (count($this->memo) > 2000) {
      $this->memo = [];
    }
    return $this->memo[$key] = $name;
  }

  public function healthy(): bool {
    return $this->og->file->disk('storage')->exists(self::FILE) && empty($this->state()['error']);
  }

  public function info(): array {
    $s = $this->state();
    return ['version' => $s['version'] ?? null, 'count' => $s['count'] ?? null, 'changed_at' => $s['changed_at'] ?? null,
      'checked_at' => $s['checked_at'] ?? null, 'error' => $s['error'] ?? null];
  }

  private function blocks(): array {
    if ($this->blocks === null) {
      $this->blocks = [];
      $doc = $this->og->file->disk('storage')->json(self::FILE, []);
      foreach (array_chunk((array) ($doc['bots'] ?? []), self::CHUNK) as $chunk) {
        $parts = array_map(static fn ($b) => str_replace('/', '\/', (string) $b[0]), $chunk);
        $this->blocks[] = ['/' . self::PREFIX . '(?:' . implode('|', $parts) . ')/i', array_map(static fn ($b) => [(string) $b[0], (string) ($b[1] ?? '')], $chunk)];
      }
    }
    return $this->blocks;
  }

  private static function wrap(string $re): string {
    return '/' . self::PREFIX . '(?:' . str_replace('/', '\/', $re) . ')/i';
  }

  private function invalid(mixed $doc): ?string {
    if (!is_array($doc) || (int) ($doc['v'] ?? 0) !== self::FORMAT || empty($doc['version']) || !is_array($doc['bots'] ?? null)) {
      return 'formato desconocido';
    }
    if (count($doc['bots']) < self::MIN_BOTS) {
      return 'lista sospechosa: ' . count($doc['bots']) . ' bots';
    }
    $bad = 0;
    foreach ($doc['bots'] as $b) {
      if (!is_array($b) || !is_string($b[0] ?? null) || @preg_match(self::wrap($b[0]), '') === false) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- counting invalid patterns of the downloaded list, not a warning.
        $bad++;
      }
    }
    return $bad > count($doc['bots']) * 0.01 ? "{$bad} patrones rotos" : null;
  }

  private function state(): array {
    return (array) $this->og->file->disk('storage')->json(self::STATE, []);
  }

  private function saveState(array $values): void {
    $this->og->file->disk('storage')->putJson(self::STATE, $values);
  }
}

