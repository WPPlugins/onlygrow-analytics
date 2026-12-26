<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\Daily;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class PluginsHandler implements OgAware {
  use OgAwareTrait;

  public const TABLE = 'daily_plugins';

  private const BATCH = 500;

  public function aggregate(string $day, string $from, string $to): void {
    $t = fn (string $name) => $this->og->db->prefixFor('app') . $name;
    $rows = $this->og->db->raw("
      SELECT p.plugin_slug, p.action, v.resource_id, v.flag, COUNT(*) AS n, COUNT(DISTINCT p.session_id) AS visits
      FROM {$t('view_plugins')} p JOIN {$t('views')} v ON v.id = p.view_id
      WHERE p.created_at >= ? AND p.created_at < ?
      GROUP BY p.plugin_slug, p.action, v.resource_id, v.flag
    ", [$from, $to]);
    $this->og->db->raw("DELETE FROM {$t(self::TABLE)} WHERE date = ?", [$day]);
    foreach (array_chunk($rows, self::BATCH) as $chunk) {
      $binds = [];
      foreach ($chunk as $r) {
        array_push($binds, $day, (int) $r['flag'], $r['plugin_slug'], $r['action'], (int) $r['resource_id'], (int) $r['n'], (int) $r['visits']);
      }
      $this->og->db->raw(
        "INSERT INTO {$t(self::TABLE)} (date, flag, plugin_slug, action, resource_id, actions, visits) VALUES "
        . implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?)')),
        $binds
      );
    }
  }
}

