<?php
namespace OnlygrowAnalytics\App\Analytics\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class GhostHelper implements OgAware {
  use OgAwareTrait;

  public const KEY_STATE   = 'ghost_key';
  public const COPY_STATE  = 'ghost';

  private const SCRIPTS = ['a.js' => 'public/app/analytics/js/tracker', 'b.js' => 'public/app/analytics/js/tracker-fp'];
  public const STATE_FILE = 'c.json';

  public function enabled(): bool {
    return function_exists('wp_upload_dir') && (bool) $this->og->helper('analytics:settings')->get('ghost_mode');
  }

  public function key(): string {
    $state = $this->og->helper('analytics:state');
    $key   = (string) $state->get(self::KEY_STATE, '');
    if (!preg_match('/^[a-z0-9]{8}$/', $key)) {
      $key = strtolower(wp_generate_password(8, false, false));
      $state->set(self::KEY_STATE, $key);
    }
    return $key;
  }

  public function endpointFile(string $default): string {
    return $this->enabled() ? $this->key() . '.php' : $default;
  }

  public function scriptUrl(string $pluginFile, string $path): string {
    if ($this->enabled()) {
      $name = array_search($path, self::SCRIPTS, true);
      $up   = wp_upload_dir(null, false);
      if ($name !== false && is_file($up['basedir'] . '/' . $this->key() . '/' . $name)) {
        return $up['baseurl'] . '/' . $this->key() . '/' . $name;
      }
    }
    return onlygrow_analytics_script_url($pluginFile, $path);
  }

  public function stateFile(): ?array {
    if (!$this->enabled()) {
      return null;
    }
    $up = wp_upload_dir(null, false);
    return [$up['basedir'] . '/' . $this->key() . '/' . self::STATE_FILE, $up['baseurl'] . '/' . $this->key() . '/' . self::STATE_FILE];
  }

  public function ensure(string $pluginFile): void {
    $dir = wp_upload_dir(null, false)['basedir'] . '/' . $this->key();
    if (!$this->enabled()) {
      if ($this->og->helper('analytics:state')->get(self::COPY_STATE)) {
        $this->og->helper('analytics:retired')->add('ghost', $dir);
        $this->og->helper('analytics:state')->forget(self::COPY_STATE);
      }
      return;
    }
    $this->og->helper('analytics:retired')->forget($dir);
    $hashes = [];
    foreach (self::SCRIPTS as $name => $path) {
      $src = $this->source($pluginFile, $path);
      $hashes[$name] = $src ? md5_file($src) : '';
    }
    $state = $this->og->helper('analytics:state')->get(self::COPY_STATE);
    $fresh = is_array($state) && ($state['hashes'] ?? []) === $hashes;
    foreach (array_keys(self::SCRIPTS) as $name) {
      $fresh = $fresh && is_file("{$dir}/{$name}");
    }
    if ($fresh) {
      return;
    }
    wp_mkdir_p($dir);
    foreach (self::SCRIPTS as $name => $path) {
      $src = $this->source($pluginFile, $path);
      if ($src) {
        $this->og->file->write("{$dir}/{$name}", (string) file_get_contents($src));
      }
    }
    $this->og->helper('analytics:state')->set(self::COPY_STATE, ['hashes' => $hashes, 'at' => $this->og->date->toMysql()]);
  }

  public function remove(): void {
    $dir = wp_upload_dir(null, false)['basedir'] . '/' . $this->key();
    foreach (array_merge(array_keys(self::SCRIPTS), [self::STATE_FILE]) as $name) {
      if (is_file("{$dir}/{$name}")) {
        wp_delete_file("{$dir}/{$name}");
      }
    }
    if (is_dir($dir) && !glob("{$dir}/*")) {
      rmdir($dir);   // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty folder the plugin created in uploads.
    }
    $this->og->helper('analytics:state')->forget(self::COPY_STATE);
  }

  private function source(string $pluginFile, string $path): ?string {
    $base = plugin_dir_path($pluginFile) . $path;
    foreach (["{$base}.min.js", "{$base}.js"] as $file) {
      if (is_file($file)) {
        return $file;
      }
    }
    return null;
  }
}

