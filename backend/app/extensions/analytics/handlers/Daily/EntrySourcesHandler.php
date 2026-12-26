<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\Daily;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class EntrySourcesHandler implements OgAware {
  use OgAwareTrait;

  public const TABLE = 'daily_entry_sources';

  public function aggregate(string $day, string $from, string $to): void {
    $t = fn (string $name) => $this->og->db->prefixFor('app') . $name;
    [$src, $srcParams] = $this->og->helper('analytics:source')->sourceSql();

    $this->og->db->raw("DELETE FROM {$t(self::TABLE)} WHERE date = ?", [$day]);
    $this->og->db->raw("
      INSERT INTO {$t(self::TABLE)} (date, flag, resource_id, source, visits)
      SELECT ?, s.flag, s.landing_resource_id, LEFT(COALESCE({$src}, ''), 190) AS src, COUNT(*)
      FROM {$t('sessions')} s LEFT JOIN {$t('referrers')} r ON r.id = s.referrer_id
      WHERE s.started_at >= ? AND s.started_at < ? AND s.landing_resource_id IS NOT NULL
      GROUP BY s.flag, s.landing_resource_id, src
    ", array_merge([$day], $srcParams, [$from, $to]));
  }
}

