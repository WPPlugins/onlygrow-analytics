<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\Daily;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class FlaggedHandler implements OgAware {
  use OgAwareTrait;

  public const TABLE = 'daily_flagged';

  public function aggregate(string $day, string $from, string $to): void {
    $t = fn (string $name) => $this->og->db->prefixFor('app') . $name;
    $this->og->db->raw("DELETE FROM {$t(self::TABLE)} WHERE date = ?", [$day]);
    $this->og->db->raw("
      INSERT INTO {$t(self::TABLE)} (date, flag, referrer_id, device_id, visits, views)
      SELECT ?, s.flag, COALESCE(s.referrer_id, 0) AS rid, COALESCE(s.device_id, 0) AS did, COUNT(*), COALESCE(SUM(s.pageviews), 0)
      FROM {$t('sessions')} s
      WHERE s.started_at >= ? AND s.started_at < ? AND s.flag > 0
      GROUP BY s.flag, rid, did
    ", [$day, $from, $to]);
  }
}

