<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;
use OnlygrowAnalytics\App\Analytics\Helpers\SettingsHelper;
use OnlygrowAnalytics\App\Analytics\Lib\Collector;

final class SpamListHandler implements OgAware {
  use OgAwareTrait;

  public const DIR  = 'analytics/spam';
  public const FILE = 'referrer-spam.txt';
  private const STATE       = 'analytics/spam/state.json';
  private const MIN_DOMAINS = 1000;

  public function run(bool $force = false): array {
    require_once $this->og->appDir('extensions/analytics/lib/Collector.php');
    $url   = (string) $this->og->helper('analytics:settings')->get('spam_source');
    if ($url === '') {
      return ['ok' => false, 'error' => 'sin spam_source'];
    }
    $res   = $this->og->http->to($url)->withHeaders(['User-Agent' => SettingsHelper::downloadAgent()])->timeout(30)->retry(1)->get();
    $raw   = is_string($res['raw'] ?? null) ? $res['raw'] : (is_string($res['data'] ?? null) ? $res['data'] : '');
    if (str_starts_with($raw, "\x1f\x8b")) {
      $raw = (string) gzdecode($raw);
    }
    $state = ['checked_at' => time(), 'source' => $url] + $this->state();

    $error   = null;
    $domains = [];
    if (!$res['success']) {
      $error = (string) ($res['error'] ?? 'HTTP ' . $res['status']);
    } elseif (count($domains = Collector::cleanSpamList($raw)) < self::MIN_DOMAINS) {
      $error = 'lista sospechosa: ' . count($domains) . ' dominios';
    }
    if ($error !== null) {
      $this->saveState(['error' => $error] + $state);
      $this->og->log->warning('spam: no se pudo poner al día la lista', ['url' => $url, 'error' => $error], ['module' => 'analytics-spam']);
      return ['ok' => false, 'error' => $error];
    }

    $hash    = md5(implode("\n", $domains));
    $path    = $this->downloaded();
    $changed = ($state['hash'] ?? '') !== $hash || !is_file($path);
    if ($changed) {
      $this->og->file->ensureDir(dirname($path));
      if (!$this->og->file->write($path, implode("\n", $domains) . "\n")) {
        $this->saveState(['error' => 'no se puede escribir ' . $path] + $state);
        return ['ok' => false, 'error' => 'write'];
      }
      $state['changed_at'] = time();
    }
    $this->saveState(['error' => null, 'hash' => $hash, 'count' => count($domains)] + $state);
    return ['ok' => true, 'count' => count($domains), 'changed' => $changed];
  }

  public function files(): array {
    return [$this->downloaded(), $this->bundled()];
  }

  public function healthy(): bool {
    return is_file($this->downloaded()) && empty($this->state()['error']);
  }

  public function info(): array {
    $state = $this->state();
    $own   = is_file($this->downloaded());
    $next  = $this->og->handler('analytics:processor')->schedule()['spam_list']['next'] ?? null;
    return [
      'enabled'    => (bool) $this->og->helper('analytics:settings')->get('block_referrer_spam'),
      'copy'       => $own ? 'download' : 'plugin',
      'count'      => count($this->domains()),
      'auto'       => (string) $this->og->helper('analytics:settings')->get('spam_source') !== '',
      'changed_at' => $own ? ($state['changed_at'] ?? null) : (filemtime($this->bundled()) ?: null),
      'checked_at' => $state['checked_at'] ?? null,
      'error'      => $state['error'] ?? null,
      'next_at'    => $next,
    ];
  }

  public function domains(): array {
    foreach ($this->files() as $file) {
      if (is_file($file)) {
        return file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
      }
    }
    return [];
  }

  private function downloaded(): string {
    return $this->og->storage(self::DIR . '/' . self::FILE);
  }

  private function bundled(): string {
    return $this->og->appDir('extensions/analytics/lib/' . self::FILE);
  }

  private function state(): array {
    return (array) $this->og->file->disk('storage')->json(self::STATE, []);
  }

  private function saveState(array $values): void {
    $this->og->file->disk('storage')->putJson(self::STATE, $values);
  }
}

