<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class ResourceHandler implements OgAware {
  use OgAwareTrait;

  private array $ids = [];
  private array $titles = [];
  private array $posts = [];

  public function resource(string $url, ?string $title): int {
    $t    = $this->t('resources');
    $hash = md5($url);
    $now  = $this->og->date->toMysql();
    if (isset($this->ids['resources'][$hash])) {
      $id = $this->ids['resources'][$hash];
    } else {
      $row = $this->og->db->raw("SELECT id, post_id FROM {$t} WHERE url_hash = ?", [$hash]);
      $id  = $row ? (int) $row[0]['id'] : 0;
      if ($id) {
        $post = $row[0]['post_id'];
        if ($post === null) {
          $post = $this->og->handler('analytics:post-views')->postIdForUrl($url);
          if ($post !== null) {
            $this->og->db->raw("UPDATE {$t} SET post_id = ? WHERE id = ?", [$post, $id]);
          }
        }
        $this->posts[$id] = (int) $post;
      }
    }

    if ($id) {
      if ($title && ($this->titles[$id] ?? null) !== $title) {
        $this->titles[$id] = $title;
        $this->og->db->raw(
          "UPDATE {$t} SET title = ?, updated_at = ? WHERE id = ? AND (title IS NULL OR title <> ?)",
          [$title, $now, $id, $title]
        );
      }
      return $this->ids['resources'][$hash] = $id;
    }

    $post = $this->og->handler('analytics:post-views')->postIdForUrl($url);
    $this->og->db->raw(
      "INSERT INTO {$t} (url, url_hash, domain, post_id, title, created_at) VALUES (?, ?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)",
      [$url, $hash, (string) $this->og->url->domain($url), $post, $title, $now]
    );
    $id = (int) $this->og->db->lastInsertId();
    $this->titles[$id] = (string) $title;
    $this->posts[$id]  = (int) $post;
    return $this->ids['resources'][$hash] = $id;
  }

  public function postId(int $resourceId): int {
    return $this->posts[$resourceId] ?? 0;
  }

  private static function isOrderKey(string $k, mixed $v): bool {
    return ($k === 'key' && is_string($v) && str_starts_with($v, 'wc_order_')) || $k === 'payment_key';
  }

  public function normalizeUrl(string $url): string {
    $parts = wp_parse_url($url);
    if (!$parts || empty($parts['host'])) {
      return $url;
    }
    $drop  = array_merge((array) $this->og->helper('analytics:settings')->get('track_url_params'),
      array_keys($this->og->helper('analytics:source')::CLICK_IDS));
    $query = [];
    parse_str($parts['query'] ?? '', $query);
    foreach (array_keys($query) as $k) {
      if (str_starts_with((string) $k, 'utm_') || in_array($k, $drop, true) || self::isOrderKey((string) $k, $query[$k])) {
        unset($query[$k]);
      }
    }
    return ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')
      . ($parts['path'] ?? '/') . ($query ? '?' . http_build_query($query) : '');
  }

  public function referrer(string $url): int {
    $domain = (string) $this->og->url->domain($url);
    $now    = $this->og->date->toMysql();
    return $this->lookupOrInsert('referrers', md5($url), static fn () => [
      'sql'   => '(domain, full_url, url_hash, created_at) VALUES (?, ?, ?, ?)',
      'binds' => [$domain, $url, md5($url), $now],
    ], 'url_hash');
  }

  public function device(string $ua, int $touch = 0, string $hints = '', string $hx = ''): int {
    $helper = $this->og->helper('analytics:device');
    $now    = $this->og->date->toMysql();
    $hash   = self::deviceHash($ua, $helper->isIpad($ua, $touch), stripos($hints, '"Brave"') !== false, $hx);
    return $this->lookupOrInsert('devices', $hash, static function () use ($helper, $ua, $touch, $hints, $hx, $hash, $now) {
      $d = $helper->detect($ua, $touch, $hints, $hx);
      return [
        'sql'   => '(device_type, brand, model, browser, browser_version, engine, os, os_version, user_agent, hints, hints_hi, list_version, user_agent_hash, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'binds' => [$d['type'], $d['brand'], $d['model'], $d['browser'], $d['browser_version'], $d['engine'], $d['os'], $d['os_version'], $ua,
                    $hints !== '' ? substr($hints, 0, 255) : null, $hx !== '' ? substr($hx, 0, 160) : null, $d['list'], $hash, $now],
      ];
    }, 'user_agent_hash');
  }

  public static function deviceHash(string $ua, bool $ipad, bool $brave, string $hx = ''): string {
    return md5($ua . ($ipad ? '|ipad' : '') . ($brave ? '|brave' : '') . ($hx !== '' ? '|hx:' . $hx : ''));
  }

  public function deviceProfile(string $visitorToken, array $dp): void {
    $now = $this->og->date->toMysql();
    $this->og->db->raw("
      INSERT INTO {$this->t('device_profiles')}
        (visitor_token, timezone, device_memory, touch_support, color_depth, languages,
         do_not_track, cookie_enabled, avail_width, avail_height, screen_width, screen_height, pixel_ratio, created_at)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
      ON DUPLICATE KEY UPDATE
        timezone       = COALESCE(VALUES(timezone), timezone),
        device_memory  = COALESCE(VALUES(device_memory), device_memory),
        touch_support  = COALESCE(VALUES(touch_support), touch_support),
        color_depth    = COALESCE(VALUES(color_depth), color_depth),
        languages      = COALESCE(VALUES(languages), languages),
        do_not_track   = COALESCE(VALUES(do_not_track), do_not_track),
        cookie_enabled = COALESCE(VALUES(cookie_enabled), cookie_enabled),
        avail_width    = COALESCE(VALUES(avail_width), avail_width),
        avail_height   = COALESCE(VALUES(avail_height), avail_height),
        screen_width   = COALESCE(VALUES(screen_width), screen_width),
        screen_height  = COALESCE(VALUES(screen_height), screen_height),
        pixel_ratio    = COALESCE(VALUES(pixel_ratio), pixel_ratio),
        updated_at     = ?
    ", [
      $visitorToken,
      ($dp['tz'] ?? '') ?: null,
      ($dp['dm'] ?? null) ?: null,
      (int) ($dp['ts'] ?? 0),
      (int) ($dp['cd'] ?? 0),
      ($dp['lg'] ?? '') ?: null,
      ($dp['dnt'] ?? '') ?: null,
      (int) ($dp['ce'] ?? 0),
      (int) ($dp['aw'] ?? 0),
      (int) ($dp['ah'] ?? 0),
      ($dp['sw'] ?? 0) ?: null,
      ($dp['sh'] ?? 0) ?: null,
      ($dp['pr'] ?? null) ?: null,
      $now,
      $now,
    ]);
  }

  private function lookupOrInsert(string $table, string $hash, callable $insert, string $hashColumn): int {
    if (isset($this->ids[$table][$hash])) {
      return $this->ids[$table][$hash];
    }
    $t   = $this->t($table);
    $row = $this->og->db->raw("SELECT id FROM {$t} WHERE {$hashColumn} = ?", [$hash]);
    if ($row) {
      return $this->ids[$table][$hash] = (int) $row[0]['id'];
    }
    ['sql' => $sql, 'binds' => $binds] = $insert();
    $this->og->db->raw("INSERT INTO {$t} {$sql} ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)", $binds);
    return $this->ids[$table][$hash] = (int) $this->og->db->lastInsertId();
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

