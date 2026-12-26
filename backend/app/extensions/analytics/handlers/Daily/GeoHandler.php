<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\Daily;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class GeoHandler implements OgAware {
  use OgAwareTrait;

  public const TABLE = 'daily_geo';

  public function aggregate(string $day, string $from, string $to): void {
    $t = fn (string $name) => $this->og->db->prefixFor('app') . $name;
    $this->og->db->raw("DELETE FROM {$t(self::TABLE)} WHERE date = ?", [$day]);
    $this->og->db->raw("
      INSERT INTO {$t(self::TABLE)} (date, flag, country_code, region, city, device_type, visits, views, bounces, duration)
      SELECT ?, s.flag,
        UPPER(COALESCE(g.country_code, '')) AS cc,
        LEFT(COALESCE(g.region, ''), 100) AS rg,
        LEFT(COALESCE(g.city, ''), 100) AS ct,
        LEFT(COALESCE(NULLIF(d.device_type, ''), 'Unknown'), 20) AS dt,
        COUNT(*), COALESCE(SUM(s.pageviews), 0), COALESCE(SUM(s.is_bounce), 0), COALESCE(SUM(s.duration), 0)
      FROM {$t('sessions')} s
        LEFT JOIN {$t('geolocations')} g ON g.id = s.geo_id
        LEFT JOIN {$t('devices')} d ON d.id = s.device_id
      WHERE s.started_at >= ? AND s.started_at < ?
      GROUP BY s.flag, cc, rg, ct, dt
    ", [$day, $from, $to]);
  }
}

