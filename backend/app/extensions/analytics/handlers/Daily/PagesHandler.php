<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\Daily;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class PagesHandler implements OgAware {
  use OgAwareTrait;

  public const TABLE = 'daily_pages';
  private const BATCH = 500;

  public function aggregate(string $day, string $from, string $to): void {
    $t     = fn (string $name) => $this->og->db->prefixFor('app') . $name;
    $pages = [];
    $empty = ['views' => 0, 'visits' => 0, 'entries' => 0, 'exits' => 0, 'bounces' => 0, 'entry_views' => 0, 'entry_duration' => 0,
              'not_found' => 0, 'duration' => 0];

    foreach ($this->og->db->raw("
      SELECT resource_id AS id, flag, COUNT(*) AS views, COUNT(DISTINCT session_id) AS visits, COALESCE(SUM(view_duration), 0) AS duration,
             SUM(page_status IN (404, 410)) AS nf
      FROM {$t('views')} WHERE viewed_at >= ? AND viewed_at < ? GROUP BY resource_id, flag
    ", [$from, $to]) as $r) {
      $k = (int) $r['id'] . '|' . (int) $r['flag'];
      $pages[$k] = array_replace($pages[$k] ?? $empty,
        ['views' => (int) $r['views'], 'visits' => (int) $r['visits'], 'duration' => (int) $r['duration'], 'not_found' => (int) $r['nf']]);
    }
    foreach ($this->og->db->raw("
      SELECT landing_resource_id AS id, flag, COUNT(*) AS entries, COALESCE(SUM(is_bounce), 0) AS bounces,
             COALESCE(SUM(pageviews), 0) AS ev, COALESCE(SUM(duration), 0) AS ed
      FROM {$t('sessions')} WHERE started_at >= ? AND started_at < ? AND landing_resource_id IS NOT NULL
      GROUP BY landing_resource_id, flag
    ", [$from, $to]) as $r) {
      $k = (int) $r['id'] . '|' . (int) $r['flag'];
      $pages[$k] = array_replace($pages[$k] ?? $empty,
        ['entries' => (int) $r['entries'], 'bounces' => (int) $r['bounces'], 'entry_views' => (int) $r['ev'], 'entry_duration' => (int) $r['ed']]);
    }
    foreach ($this->og->db->raw("
      SELECT v.resource_id AS id, v.flag, COUNT(*) AS exits
      FROM (SELECT MAX(v.id) AS id FROM {$t('views')} v JOIN {$t('sessions')} s ON s.id = v.session_id
            WHERE s.started_at >= ? AND s.started_at < ? GROUP BY v.session_id) last
      JOIN {$t('views')} v ON v.id = last.id
      GROUP BY v.resource_id, v.flag
    ", [$from, $to]) as $r) {
      $k = (int) $r['id'] . '|' . (int) $r['flag'];
      $pages[$k] = array_replace($pages[$k] ?? $empty, ['exits' => (int) $r['exits']]);
    }

    $this->og->db->raw("DELETE FROM {$t(self::TABLE)} WHERE date = ?", [$day]);
    foreach (array_chunk($pages, self::BATCH, true) as $chunk) {
      $binds = [];
      foreach ($chunk as $key => $p) {
        [$id, $flag] = explode('|', (string) $key);
        array_push($binds, $day, (int) $flag, (int) $id, $p['views'], $p['visits'], $p['entries'], $p['exits'], $p['bounces'],
          $p['entry_views'], $p['entry_duration'], $p['not_found'], $p['duration']);
      }
      $this->og->db->raw(
        "INSERT INTO {$t(self::TABLE)} (date, flag, resource_id, views, visits, entries, exits, bounces, entry_views, entry_duration, not_found, duration) VALUES "
        . implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')),
        $binds
      );
    }
  }
}

