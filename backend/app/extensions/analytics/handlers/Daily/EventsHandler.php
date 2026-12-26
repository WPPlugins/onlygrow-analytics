<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\Daily;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class EventsHandler implements OgAware {
  use OgAwareTrait;

  public const TABLE = 'daily_events';

  public function aggregate(string $day, string $from, string $to): void {
    $t = fn (string $name) => $this->og->db->prefixFor('app') . $name;
    $this->og->db->raw("DELETE FROM {$t(self::TABLE)} WHERE date = ?", [$day]);
    $this->og->db->raw("
      INSERT INTO {$t(self::TABLE)} (date, flag, event_type, resource_id, events, visits)
      SELECT ?, fs.flag, e.event_type, COALESCE(v.resource_id, 0) AS rid, COUNT(*), COUNT(DISTINCT e.session_id)
      FROM {$t('events')} e LEFT JOIN {$t('views')} v ON v.id = e.view_id JOIN {$t('sessions')} fs ON fs.id = e.session_id
      WHERE e.occurred_at >= ? AND e.occurred_at < ?
      GROUP BY fs.flag, e.event_type, rid
    ", [$day, $from, $to]);
  }
}

