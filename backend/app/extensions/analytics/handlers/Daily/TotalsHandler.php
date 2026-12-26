<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\Daily;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class TotalsHandler implements OgAware {
  use OgAwareTrait;

  public const TABLE = 'daily_totals';

  public function aggregate(string $day, string $from, string $to): void {
    $t    = fn (string $name) => $this->og->db->prefixFor('app') . $name;
    $zero = ['views' => 0, 'visits' => 0, 'visitors' => 0, 'new_visitors' => 0, 'bounces' => 0, 'duration' => 0, 'actions' => 0, 'max_actions' => 0];
    $rows = [0 => $zero];
    foreach ($this->og->db->raw("SELECT flag, COUNT(*) AS n FROM {$t('views')} WHERE viewed_at >= ? AND viewed_at < ? GROUP BY flag", [$from, $to]) as $r) {
      $rows[(int) $r['flag']] = ['views' => (int) $r['n']] + ($rows[(int) $r['flag']] ?? $zero);
    }
    foreach ($this->og->db->raw("
      SELECT s.flag, COUNT(*) AS visits, COUNT(DISTINCT s.visitor_id) AS visitors,
        COUNT(DISTINCT CASE WHEN v.first_seen_at >= ? AND v.first_seen_at < ? THEN s.visitor_id END) AS new_visitors,
        COALESCE(SUM(s.is_bounce), 0) AS bounces, COALESCE(SUM(s.duration), 0) AS duration
      FROM {$t('sessions')} s JOIN {$t('visitors')} v ON v.id = s.visitor_id
      WHERE s.started_at >= ? AND s.started_at < ?
      GROUP BY s.flag
    ", [$from, $to, $from, $to]) as $r) {
      $k = (int) $r['flag'];
      $rows[$k] = ['views' => ($rows[$k] ?? $zero)['views']] + array_map('intval', array_intersect_key($r, $zero));
    }
    foreach ($this->og->db->raw("
      SELECT flag, COALESCE(SUM(n), 0) AS actions, COALESCE(MAX(n), 0) AS max_actions FROM (
        SELECT s.flag, s.pageviews
          + (SELECT COUNT(*) FROM {$t('events')} e WHERE e.session_id = s.id)
          + (SELECT COUNT(*) FROM {$t('view_plugins')} p WHERE p.session_id = s.id AND p.action <> 'view') AS n
        FROM {$t('sessions')} s
        WHERE s.started_at >= ? AND s.started_at < ?
      ) a GROUP BY flag
    ", [$from, $to]) as $r) {
      $k = (int) $r['flag'];
      $rows[$k] = ['actions' => (int) $r['actions'], 'max_actions' => (int) $r['max_actions']] + ($rows[$k] ?? $zero);
    }
    $this->og->db->raw("DELETE FROM {$t(self::TABLE)} WHERE date = ?", [$day]);
    $now   = $this->og->date->toMysql();
    $binds = [];
    foreach ($rows as $flag => $r) {
      $r += $zero;
      array_push($binds, $day, $flag, $r['views'], $r['visits'], $r['visitors'], $r['new_visitors'], $r['bounces'], $r['duration'],
        $r['actions'], $r['max_actions'], $now);
    }
    $this->og->db->raw(
      "INSERT INTO {$t(self::TABLE)} (date, flag, views, visits, visitors, new_visitors, bounces, duration, actions, max_actions, created_at) VALUES "
      . implode(', ', array_fill(0, count($rows), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')),
      $binds
    );
  }

}

