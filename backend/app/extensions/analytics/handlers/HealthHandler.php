<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class HealthHandler implements OgAware {
  use OgAwareTrait;

  private const EXPECT = 5;
  private const QUIET_MIN = 3600;
  private const WINDOW_MAX = 6 * 3600;
  private const DAYS = 14;
  private const BEHIND_HOURS = 3;
  private const CACHE_TTL = 600;

  public function status(bool $fresh = false): array {
    $key = 'analytics:health';
    if (!$fresh && is_array($cached = $this->og->cache->get($key))) {
      return $cached;
    }
    $out = $this->measure();
    $this->og->cache->set($key, $out, self::CACHE_TTL);
    return $out;
  }

  private function measure(): array {
    if ($this->og->helper('analytics:settings')->get('tracking_paused')) {
      return ['state' => 'paused', 'last_hit' => null, 'quiet_minutes' => 0, 'expected' => 0.0, 'oldest_queue_hours' => 0.0];
    }
    $now   = time();
    $queue = $this->queue();
    $p     = $this->og->db->prefixFor('app');
    $clean = $this->og->helper('analytics:flag')->clean();
    $max  = $this->og->db->raw("SELECT MAX(viewed_at) AS m FROM {$p}views WHERE 1 = 1{$clean}")[0]['m'] ?? null;
    $last = max($max ? (int) strtotime($max . ' UTC') : 0, $queue['newest']);
    $out  = [
      'state'              => 'ok',
      'last_hit'           => $last ?: null,
      'quiet_minutes'      => $last ? intdiv($now - $last, 60) : 0,
      'expected'           => 0.0,
      'oldest_queue_hours' => $queue['oldest'] ? round(($now - $queue['oldest']) / 3600, 1) : 0.0,
    ];
    $first = $this->og->db->raw("SELECT MIN(date) AS d FROM {$p}daily_totals")[0]['d'] ?? null;
    if (!$max || !$first || strtotime((string) $first) > $now - 3 * 86400) {
      $out['state'] = 'new';
      return $out;
    }
    if ($out['oldest_queue_hours'] >= self::BEHIND_HOURS) {
      $out['state'] = 'behind';
      return $out;
    }
    $quiet = $now - $last;
    if ($quiet < self::QUIET_MIN) {
      return $out;
    }
    $win   = min($quiet, self::WINDOW_MAX);
    $where = [];
    $binds = [];
    for ($d = 1; $d <= self::DAYS; $d++) {
      $where[] = '(viewed_at >= ? AND viewed_at < ?)';
      array_push($binds, gmdate('Y-m-d H:i:s', $now - $win - $d * 86400), gmdate('Y-m-d H:i:s', $now - $d * 86400));
    }
    $n = (int) ($this->og->db->raw("SELECT COUNT(*) AS n FROM {$p}views WHERE (" . implode(' OR ', $where) . "){$clean}", $binds)[0]['n'] ?? 0);
    $out['expected'] = round($n / self::DAYS, 1);
    if ($out['expected'] >= self::EXPECT) {
      $out['state'] = 'stopped';
    }
    return $out;
  }

  private function queue(): array {
    $track = $this->og->load('handler', 'analytics:track');
    $dir   = $this->og->storage($track::QUEUE);
    $files = array_merge($this->og->file->files($dir, 'tracking-*.jsonl'), $this->og->file->files($dir, 'tracking-*.processing'));
    $newest = $oldest = 0;
    foreach ($files as $f) {
      $newest = max($newest, (int) ($this->og->file->modified($f) ?? 0));
      if (preg_match('/tracking-(\d{4}-\d{2}-\d{2})-(\d{2})(?:-(\d{2}))?\./', basename($f), $m)) {
        $ts     = (int) strtotime("{$m[1]} {$m[2]}:" . ($m[3] ?? '00') . ':00 UTC');
        $oldest = $oldest ? min($oldest, $ts) : $ts;
      }
    }
    return ['newest' => $newest, 'oldest' => $oldest];
  }
}

