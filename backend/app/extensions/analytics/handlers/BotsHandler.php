<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class BotsHandler implements OgAware {
  use OgAwareTrait;

  public const EVERY = 3600;
  private const CHUNK = 500;

  public function run(bool $force = false): array {
    $time = $this->og->helper('analytics:time');
    [$from] = $time->dayBounds($time->today());
    return $this->mark($from, $this->og->date->toMysql('@' . time()));
  }

  public function mark(string $from, string $to): array {
    $limit = (int) $this->og->helper('analytics:settings')->get('bot_view_threshold');
    if ($limit <= 0) {
      return ['visitors' => 0, 'sessions' => 0];
    }
    $sess = $this->t('sessions');
    $ids = array_map('intval', array_column($this->og->db->raw(
      "SELECT visitor_id FROM {$sess} WHERE started_at >= ? AND started_at < ? AND flag = 0
       GROUP BY visitor_id HAVING SUM(pageviews) > ?",
      [$from, $to, $limit]
    ), 'visitor_id'));
    if (!$ids) {
      return ['visitors' => 0, 'sessions' => 0];
    }
    $sessions = 0;
    foreach (array_chunk($ids, self::CHUNK) as $part) {
      $in  = implode(',', array_fill(0, count($part), '?'));
      $sid = array_map('intval', array_column($this->og->db->raw(
        "SELECT id FROM {$sess} WHERE visitor_id IN ({$in}) AND started_at >= ? AND started_at < ? AND flag = 0",
        array_merge($part, [$from, $to])
      ), 'id'));
      foreach (array_chunk($sid, self::CHUNK) as $chunk) {
        $sin = implode(',', array_fill(0, count($chunk), '?'));
        $this->og->db->raw("UPDATE {$sess} SET flag = 2 WHERE id IN ({$sin}) AND flag = 0", $chunk);
        $this->og->db->raw("UPDATE {$this->t('views')} SET flag = 2 WHERE session_id IN ({$sin}) AND flag = 0", $chunk);
      }
      $sessions += count($sid);
      $this->og->db->raw(
        "UPDATE {$this->t('visitors')} SET flag = 2 WHERE id IN ({$in}) AND first_seen_at >= ? AND first_seen_at < ? AND flag = 0",
        array_merge($part, [$from, $to])
      );
    }
    $this->og->log->info('bots: visitantes sobre el límite de vistas', ['visitors' => count($ids), 'sessions' => $sessions,
      'limit' => $limit, 'from' => $from, 'to' => $to], ['module' => 'analytics-bots']);
    if ($ids && function_exists('do_action')) {
      do_action('onlygrow_analytics_bots_flagged', ['visitors' => count($ids), 'sessions' => $sessions, 'from' => $from, 'to' => $to]);
    }
    return ['visitors' => count($ids), 'sessions' => $sessions];
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

