<?php
namespace OnlygrowAnalytics\App\Analytics\Helpers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class RetiredHelper implements OgAware {
  use OgAwareTrait;

  public const KEY  = 'retired';
  public const DAYS = 30;
  private const GHOST_FILES = ['a.js', 'b.js', 'c.json'];

  public function list(?string $kind = null): array {
    $all = (array) $this->og->helper('analytics:state')->get(self::KEY, []);
    return array_values(array_filter($all, static fn ($r) => is_array($r) && !empty($r['path']) && ($kind === null || ($r['kind'] ?? '') === $kind)));
  }

  public function add(string $kind, string $path): void {
    $list = $this->list();
    foreach ($list as $r) {
      if ($r['path'] === $path) {
        return;
      }
    }
    $list[] = ['kind' => $kind, 'path' => $path, 'until' => time() + self::DAYS * DAY_IN_SECONDS];
    $this->save($list);
    if (Og::isWordPress()) {
      $this->og->externalPlugin('cache', 'purger')->purge();
    }
  }

  public function forget(string $path): void {
    $list = $this->list();
    $keep = array_values(array_filter($list, static fn ($r) => $r['path'] !== $path));
    if (count($keep) !== count($list)) {
      $this->save($keep);
    }
  }

  public function run(bool $force = false): array {
    $keep = [];
    $removed = 0;
    foreach ($this->list() as $r) {
      if (!$force && (int) $r['until'] > time()) {
        $keep[] = $r;
        continue;
      }
      $this->remove($r);
      $removed++;
    }
    $this->save($keep);
    return ['removed' => $removed, 'kept' => count($keep)];
  }

  private function remove(array $r): void {
    $path = (string) $r['path'];
    if ($r['kind'] === 'endpoint') {
      if (preg_match('/^(onlygrow-analytics-collect|[a-z0-9]{8})\.php$/', basename($path)) && is_file($path)) {
        $this->og->file->delete($path);
      }
      return;
    }
    if (!preg_match('/^[a-z0-9]{8}$/', basename($path)) || !is_dir($path)) {
      return;
    }
    foreach (self::GHOST_FILES as $name) {
      if (is_file("{$path}/{$name}")) {
        $this->og->file->delete("{$path}/{$name}");
      }
    }
    if (!glob("{$path}/*")) {
      rmdir($path);   // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty folder the plugin created in uploads.
    }
  }

  private function save(array $list): void {
    $state = $this->og->helper('analytics:state');
    $list ? $state->set(self::KEY, $list) : $state->forget(self::KEY);
  }
}

