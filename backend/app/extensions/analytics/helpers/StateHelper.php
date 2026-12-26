<?php
namespace OnlygrowAnalytics\App\Analytics\Helpers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class StateHelper implements OgAware {
  use OgAwareTrait;

  private const LEGACY = [
    'collect'          => '_collect',
    'ghost'            => '_ghost',
    'ghost_key'        => '_ghost_key',
    'secret'           => '_secret',
    'post_views_ready' => '_post_views_ready',
  ];
  private const FILE = 'analytics/state.json';

  private ?array $data = null;

  public function get(string $key, mixed $default = null): mixed {
    return $this->load()[$key] ?? $default;
  }

  public function set(string $key, mixed $value): void {
    $data = $this->load();
    if ($value === null) {
      unset($data[$key]);
    } else {
      $data[$key] = $value;
    }
    $this->data = $data;
    $this->save();
  }

  public function forget(string $key): void {
    $this->set($key, null);
  }

  public function optionName(): string {
    return str_replace('-', '_', $this->og->slug()) . '_state';
  }

  private function load(): array {
    if ($this->data !== null) {
      return $this->data;
    }
    if (!Og::isWordPress()) {
      return $this->data = (array) $this->og->file->disk('storage')->json(self::FILE, []);
    }
    $raw = get_option($this->optionName(), null);
    if ($raw === null) {
      return $this->data = $this->migrate();
    }
    $data = is_string($raw) ? json_decode($raw, true) : null;
    return $this->data = is_array($data) ? $data : [];
  }

  private function migrate(): array {
    $base = str_replace('-', '_', $this->og->slug());
    $data = [];
    foreach (self::LEGACY as $key => $suffix) {
      $old = get_option($base . $suffix, null);
      if ($old !== null && $old !== false && $old !== '') {
        $data[$key] = $old;
      }
    }
    $this->data = $data;
    $this->save();
    foreach (self::LEGACY as $suffix) {
      delete_option($base . $suffix);
    }
    return $data;
  }

  private function save(): void {
    $data = $this->data ?? [];
    if (!Og::isWordPress()) {
      $this->og->file->disk('storage')->putJson(self::FILE, $data);
      return;
    }
    update_option($this->optionName(), (string) wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true);
  }
}

