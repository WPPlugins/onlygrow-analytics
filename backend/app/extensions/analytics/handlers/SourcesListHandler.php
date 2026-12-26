<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;
use OnlygrowAnalytics\App\Analytics\Helpers\SettingsHelper;

final class SourcesListHandler implements OgAware {
  use OgAwareTrait;

  public const FILE   = 'analytics/sources/sources.json';
  public const FORMAT = 1;
  private const STATE = 'analytics/sources/state.json';
  private const MIN_PAYMENT = 10;

  private ?array $list = null;

  public function run(bool $force = false): array {
    $url = (string) $this->og->helper('analytics:settings')->get('sources_source');
    if ($url === '') {
      return ['ok' => false, 'error' => 'sin sources_source'];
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
      $this->og->log->warning('fuentes: no se pudo poner al día la lista', ['url' => $url, 'error' => $error], ['module' => 'analytics-sources']);
      return ['ok' => false, 'error' => $error];
    }
    $clean   = ['v' => self::FORMAT, 'version' => (string) $doc['version'], 'payment' => self::domains($doc['payment']), 'ai' => self::domains($doc['ai'] ?? [])];
    $changed = ($state['version'] ?? '') !== $clean['version'] || !$this->og->file->disk('storage')->exists(self::FILE);
    if ($changed) {
      $path = $this->og->storage(self::FILE);
      $this->og->file->ensureDir(dirname($path));
      if (!$this->og->file->write($path, (string) json_encode($clean, JSON_UNESCAPED_SLASHES))) {
        $this->saveState(['error' => 'no se puede escribir ' . self::FILE] + $state);
        return ['ok' => false, 'error' => 'write'];
      }
      $state['changed_at'] = time();
      $this->list = null;
    }
    $this->saveState(['error' => null, 'version' => $clean['version'], 'payment' => count($clean['payment']), 'ai' => count($clean['ai'])] + $state);
    return ['ok' => true, 'version' => $clean['version'], 'changed' => $changed];
  }

  public function payment(string $domain): ?string {
    $domain = strtolower(preg_replace('/^www\./i', '', trim($domain)) ?? '');
    if ($domain === '') {
      return null;
    }
    foreach ($this->load()['payment'] as $d) {
      if ($domain === $d || str_ends_with($domain, '.' . $d)) {
        return $d;
      }
    }
    return null;
  }

  public function ai(): array {
    return $this->load()['ai'];
  }

  public function healthy(): bool {
    return $this->og->file->disk('storage')->exists(self::FILE) && empty($this->state()['error']);
  }

  public function info(): array {
    $s = $this->state();
    return ['version' => $s['version'] ?? null, 'payment' => $s['payment'] ?? null, 'ai' => $s['ai'] ?? null,
      'changed_at' => $s['changed_at'] ?? null, 'checked_at' => $s['checked_at'] ?? null, 'error' => $s['error'] ?? null];
  }

  private function load(): array {
    if ($this->list === null) {
      $doc = $this->og->file->disk('storage')->json(self::FILE, []);
      $this->list = ['payment' => self::domains($doc['payment'] ?? []), 'ai' => self::domains($doc['ai'] ?? [])];
    }
    return $this->list;
  }

  private function invalid(mixed $doc): ?string {
    if (!is_array($doc) || (int) ($doc['v'] ?? 0) !== self::FORMAT || empty($doc['version']) || !is_array($doc['payment'] ?? null)) {
      return 'formato desconocido';
    }
    $n = count(self::domains($doc['payment']));
    return $n < self::MIN_PAYMENT ? "lista sospechosa: {$n} pasarelas" : null;
  }

  private static function domains(mixed $list): array {
    $out = [];
    foreach ((array) $list as $d) {
      $d = strtolower(trim((string) $d));
      if ($d !== '' && strlen($d) <= 253 && preg_match('/^([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $d)) {
        $out[$d] = true;
      }
    }
    return array_keys($out);
  }

  private function state(): array {
    return (array) $this->og->file->disk('storage')->json(self::STATE, []);
  }

  private function saveState(array $values): void {
    $this->og->file->disk('storage')->putJson(self::STATE, $values);
  }
}

