<?php
namespace OnlygrowAnalytics\App\Analytics\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class JourneyHelper implements OgAware {
  use OgAwareTrait;

  public const LITE_DAY = 30;
  private const KEY = 'installed_at';
  private const VERSION_KEY = 'installed_version';
  private const REPAIR_SINCE = '2026-10-20 15:00:00';

  private ?string $store = null;

  public function installedAt(): string {
    $state = $this->og->helper('analytics:state');
    $at    = (string) $state->get(self::KEY, '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $at)) {
      $at = $this->firstSeen() ?? $this->og->date->toMysql();
      $state->set(self::KEY, $at);
      if ((string) $state->get(self::VERSION_KEY, '') === '') {
        $state->set(self::VERSION_KEY, $this->hasVisitors() ? '0' : $this->version());
      }
    }
    return $at;
  }

  public function installedVersion(): string {
    $this->installedAt();
    $state = $this->og->helper('analytics:state');
    $v     = (string) $state->get(self::VERSION_KEY, '');
    if ($v === '0' && (string) $state->get(self::KEY, '') >= self::REPAIR_SINCE) {
      $state->set(self::VERSION_KEY, $v = '0.2.13');
    }
    if ($v === '') {
      $state->set(self::VERSION_KEY, $v = '0');
    }
    return $v;
  }

  private function hasVisitors(): bool {
    return (bool) $this->og->db->raw('SELECT 1 AS x FROM ' . $this->og->db->prefixFor('app') . 'visitors LIMIT 1');
  }

  public function version(): string {
    $file = $this->og->dir($this->og->slug() . '.php');
    return function_exists('get_file_data') && is_readable($file) ? (string) get_file_data($file, ['v' => 'Version'], 'plugin')['v'] : '';
  }

  public function day(): int {
    return max(0, intdiv(time() - (int) strtotime($this->installedAt() . ' UTC'), 86400));
  }

  public function store(): ?string {
    if ($this->store === null) {
      $this->store = match (true) {
        class_exists('WooCommerce')                                          => 'woocommerce',
        defined('EDD_VERSION') || class_exists('Easy_Digital_Downloads')     => 'edd',
        defined('SURECART_PLUGIN_FILE') || class_exists('SureCart\\Plugin')  => 'surecart',
        defined('MEPR_VERSION')                                              => 'memberpress',
        default                                                              => '',
      };
    }
    return $this->store !== '' ? $this->store : null;
  }

  public function lite(): bool {
    return $this->store() !== null ? $this->day() >= 1 : $this->day() >= self::LITE_DAY;
  }

  public function toArray(): array {
    return ['installed_at' => $this->installedAt(), 'day' => $this->day(), 'store' => $this->store(), 'lite' => $this->lite()];
  }

  private function firstSeen(): ?string {
    $dates = [];
    try {
      $m = $this->og->db->raw(
        'SELECT MIN(ran_at) AS d FROM ' . $this->og->db->prefixFor() . 'migrations WHERE plugin = ?',
        [$this->og->slug()]
      );
      $dates[] = (string) ($m[0]['d'] ?? '');
    } catch (\Throwable) {
    }
    $v = $this->og->db->raw('SELECT MIN(first_seen_at) AS d FROM ' . $this->og->db->prefixFor('app') . 'visitors');
    $dates[] = (string) ($v[0]['d'] ?? '');
    $dates = array_filter($dates);
    return $dates ? min($dates) : null;
  }
}

