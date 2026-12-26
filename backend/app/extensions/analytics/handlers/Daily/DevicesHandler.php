<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\Daily;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class DevicesHandler implements OgAware {
  use OgAwareTrait;

  public const TABLE = 'daily_devices';

  public function aggregate(string $day, string $from, string $to): void {
    $t = fn (string $name) => $this->og->db->prefixFor('app') . $name;
    $this->og->db->raw("DELETE FROM {$t(self::TABLE)} WHERE date = ?", [$day]);
    $this->og->db->raw("
      INSERT INTO {$t(self::TABLE)} (date, flag, device_type, browser, os, visits, views, bounces, duration)
      SELECT ?, s.flag,
        LEFT(COALESCE(NULLIF(d.device_type, ''), 'Unknown'), 20) AS dt,
        LEFT(COALESCE(NULLIF(d.browser, ''), 'Unknown'), 100) AS br,
        LEFT(COALESCE(NULLIF(d.os, ''), 'Unknown'), 100) AS so,
        COUNT(*), COALESCE(SUM(s.pageviews), 0), COALESCE(SUM(s.is_bounce), 0), COALESCE(SUM(s.duration), 0)
      FROM {$t('sessions')} s LEFT JOIN {$t('devices')} d ON d.id = s.device_id
      WHERE s.started_at >= ? AND s.started_at < ?
      GROUP BY s.flag, dt, br, so
    ", [$day, $from, $to]);
  }
}

