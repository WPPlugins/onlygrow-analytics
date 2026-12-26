<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class MonthlyVisitorsHandler implements OgAware {
  use OgAwareTrait;

  public const TABLE = 'monthly_visitors';
  private const PER_RUN = 2;

  public function run(string $since): array {
    $time = $this->og->helper('analytics:time');
    $last = $this->og->db->raw("SELECT MAX(date) AS d FROM {$this->t('daily_totals')}")[0]['d'] ?? null;
    if (!$last) {
      return ['months' => []];
    }
    $done  = array_flip(array_column($this->og->db->raw("SELECT DISTINCT month FROM {$this->t(self::TABLE)} WHERE dim = 'site'"), 'month'));
    $oldest = $this->og->db->raw("SELECT MIN(started_at) AS d FROM {$this->t('sessions')}")[0]['d'] ?? null;
    if (!$oldest) {
      return ['months' => []];
    }
    $cut   = $this->og->date->addDays(substr($since, 0, 10), 2);
    $first = substr(max(substr((string) $oldest, 0, 10), $cut), 0, 8) . '01';
    if ($cut > $first && $cut > substr((string) $oldest, 0, 10)) {
      $first = gmdate('Y-m-01', strtotime($first . ' +1 month'));
    }
    $made = [];
    for ($m = $first; count($made) < self::PER_RUN; $m = gmdate('Y-m-01', strtotime($m . ' +1 month'))) {
      $end = gmdate('Y-m-t', strtotime($m));
      if ($end > $last) {
        break;
      }
      if (!isset($done[$m])) {
        $this->aggregate($m, $time->dayBounds($m)[0], $time->dayBounds($end)[1]);
        $made[] = $m;
      }
    }
    return ['months' => $made];
  }

  public function aggregate(string $month, string $from, string $to): void {
    $helper = $this->og->helper('analytics:source');
    [$src, $sp] = $helper->sourceSql();
    [$chn, $cp] = $helper->channelSql();
    $s   = $this->t('sessions');
    $ref = "LEFT JOIN {$this->t('referrers')} r ON r.id = s.referrer_id";
    $geo = "LEFT JOIN {$this->t('geolocations')} g ON g.id = s.geo_id";
    $dev = "LEFT JOIN {$this->t('devices')} d ON d.id = s.device_id";
    $cc  = "UPPER(COALESCE(g.country_code, ''))";
    $dims = [
      'site'    => ["''", '', [], ''],
      'entry'   => ['s.landing_resource_id', '', [], ' AND s.landing_resource_id IS NOT NULL'],
      'source'  => ["COALESCE({$src}, '')", $ref, $sp, ''],
      'channel' => [$chn, $ref, $cp, ''],
      'country' => [$cc, $geo, [], ''],
      'region'  => ["CONCAT({$cc}, '|', g.region)", $geo, [], " AND g.region IS NOT NULL AND g.region <> ''"],
      'city'    => ["CONCAT({$cc}, '|', g.city)", $geo, [], " AND g.city IS NOT NULL AND g.city <> ''"],
      'device'  => ["COALESCE(NULLIF(d.device_type, ''), 'Unknown')", $dev, [], ''],
      'os'      => ["COALESCE(NULLIF(d.os, ''), 'Unknown')", $dev, [], ''],
      'browser' => ["COALESCE(NULLIF(d.browser, ''), 'Unknown')", $dev, [], ''],
    ];
    $this->og->db->raw("DELETE FROM {$this->t(self::TABLE)} WHERE month = ?", [$month]);
    foreach ($dims as $dim => [$key, $join, $kp, $extra]) {
      $this->og->db->raw(
        "INSERT INTO {$this->t(self::TABLE)} (month, flag, dim, k, visitors)
         SELECT ?, s.flag, ?, LEFT({$key}, 190) AS k, COUNT(DISTINCT s.visitor_id)
         FROM {$s} s {$join}
         WHERE s.started_at >= ? AND s.started_at < ?{$extra}
         GROUP BY s.flag, k",
        array_merge([$month, $dim], $kp, [$from, $to])
      );
    }
    $this->og->db->raw(
      "INSERT IGNORE INTO {$this->t(self::TABLE)} (month, flag, dim, k, visitors) VALUES (?, 0, 'site', '', 0)", [$month]
    );
    $this->og->db->raw(
      "INSERT INTO {$this->t(self::TABLE)} (month, flag, dim, k, visitors)
       SELECT ?, s.flag, 'page', v.resource_id, COUNT(DISTINCT s.visitor_id)
       FROM {$this->t('views')} v JOIN {$s} s ON s.id = v.session_id
       WHERE v.viewed_at >= ? AND v.viewed_at < ?
       GROUP BY s.flag, v.resource_id",
      [$month, $from, $to]
    );
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

