<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class EraseIpHandler implements OgAware {
  use OgAwareTrait;

  public const MAX_RULES = 200;
  private const CHUNK = 500;

  public function run(array $rules, bool $erase): array {
    if (!$rules) {
      return ['status' => 'ok', 'ips' => 0, 'visits' => 0, 'views' => 0];
    }
    if (!$erase) {
      $found = $this->find($rules);
      unset($found['_sessions'], $found['_ips']);
      return ['status' => 'ok'] + $found;
    }
    $processor = $this->og->load('handler', 'analytics:processor');
    if ($this->og->throttle->hit($processor::LOCK, 1, 300) > 0) {
      return ['status' => 'busy', 'ips' => 0, 'visits' => 0, 'views' => 0];
    }
    try {
      $queue = $this->eraseQueue($rules);
      $found = $this->find($rules);
      $days  = $this->eraseStored($found['_sessions'], $found['_ips']);
      unset($found['_sessions'], $found['_ips']);
      $this->og->log->info('datos de IP borrados', $found + ['days' => $days], ['module' => 'analytics-erase-ip']);
      return ['status' => 'ok'] + $found + ['days' => $days, 'queue_lines' => $queue];
    } finally {
      $this->og->throttle->clear($processor::LOCK);
    }
  }

  private function find(array $rules): array {
    $collector = $this->collector();
    $ips       = [];
    $exact     = array_values(array_filter($rules, fn ($r) => filter_var($r, FILTER_VALIDATE_IP) !== false));
    if (count($exact) === count($rules)) {
      $ips = array_values(array_unique(array_merge($exact, array_map(fn ($r) => $this->og->helper('analytics:settings')->storedIp($r), $exact))));
    } else {
      foreach ($this->og->db->raw("SELECT DISTINCT ip FROM {$this->t('sessions')} WHERE ip IS NOT NULL AND ip <> ''") as $row) {
        foreach ($rules as $rule) {
          if ($collector::ipMatches((string) $row['ip'], $rule)) {
            $ips[] = (string) $row['ip'];
            break;
          }
        }
      }
    }
    $sessions = [];
    $stored   = [];
    foreach (array_chunk($ips, self::CHUNK) as $chunk) {
      $in = implode(', ', array_fill(0, count($chunk), '?'));
      foreach ($this->og->db->raw("SELECT id, ip FROM {$this->t('sessions')} WHERE ip IN ({$in})", $chunk) as $row) {
        $sessions[]              = (int) $row['id'];
        $stored[(string) $row['ip']] = true;
      }
    }
    $views = 0;
    foreach (array_chunk($sessions, self::CHUNK) as $chunk) {
      $in     = implode(', ', array_fill(0, count($chunk), '?'));
      $views += (int) ($this->og->db->raw("SELECT COUNT(*) AS n FROM {$this->t('views')} WHERE session_id IN ({$in})", $chunk)[0]['n'] ?? 0);
    }
    $matched = count($stored);
    $visits  = count($sessions);
    return ['ips' => $visits ? $matched : 0, 'visits' => $visits, 'views' => $views, '_sessions' => $sessions, '_ips' => $ips];
  }

  private function eraseStored(array $sessions, array $ips): int {
    $time    = $this->og->helper('analytics:time');
    $zone    = $time->dayZone();
    $touched = [];
    foreach (array_chunk($sessions, self::CHUNK) as $chunk) {
      $in = implode(', ', array_fill(0, count($chunk), '?'));
      $span = $this->og->db->raw("SELECT MIN(started_at) AS a, MAX(COALESCE(last_seen_at, ended_at, started_at)) AS b FROM {$this->t('sessions')} WHERE id IN ({$in})", $chunk)[0] ?? [];
      if (!empty($span['a'])) {
        $d   = (new \DateTimeImmutable($span['a'] . ' UTC'))->setTimezone($zone)->setTime(0, 0);
        $end = (new \DateTimeImmutable($span['b'] . ' UTC'))->setTimezone($zone)->format('Y-m-d');
        for (; $d->format('Y-m-d') <= $end; $d = $d->modify('+1 day')) {
          $touched[$d->format('Y-m-d')] = true;
        }
      }
      $visitors = array_map(fn ($r) => (int) $r['visitor_id'], $this->og->db->raw("SELECT DISTINCT visitor_id FROM {$this->t('sessions')} WHERE id IN ({$in})", $chunk));
      foreach (['view_plugins', 'events', 'views'] as $table) {
        $this->og->db->raw("DELETE FROM {$this->t($table)} WHERE session_id IN ({$in})", $chunk);
      }
      $this->og->db->raw("DELETE FROM {$this->t('sessions')} WHERE id IN ({$in})", $chunk);
      if ($visitors) {
        $vin = implode(', ', array_fill(0, count($visitors), '?'));
        $gone = array_column($this->og->db->raw("
          SELECT v.visitor_token FROM {$this->t('visitors')} v LEFT JOIN {$this->t('sessions')} s ON s.visitor_id = v.id
          WHERE v.id IN ({$vin}) AND s.id IS NULL
        ", $visitors), 'visitor_token');
        $this->og->db->raw("
          DELETE v FROM {$this->t('visitors')} v LEFT JOIN {$this->t('sessions')} s ON s.visitor_id = v.id
          WHERE v.id IN ({$vin}) AND s.id IS NULL
        ", $visitors);
        if ($gone && function_exists('do_action')) {
          do_action('onlygrow_analytics_visitors_erased', array_values(array_filter($gone)));
        }
      }
    }
    foreach (array_chunk(array_values(array_unique($ips)), self::CHUNK) as $chunk) {
      $hashes = array_map('md5', $chunk);
      $this->og->db->raw("DELETE FROM {$this->t('geolocations')} WHERE ip_hash IN (" . implode(', ', array_fill(0, count($hashes), '?')) . ')', $hashes);
    }

    $made = 0;
    if ($touched) {
      $oldest = $this->og->db->raw("SELECT MIN(viewed_at) AS d FROM {$this->t('views')}")[0]['d'] ?? null;
      $first  = $oldest ? (new \DateTimeImmutable($oldest . ' UTC'))->setTimezone($zone)->modify('+1 day')->format('Y-m-d') : null;
      $days   = array_keys($touched);
      $in     = implode(', ', array_fill(0, count($days), '?'));
      $closed = array_column($this->og->db->raw("SELECT date FROM {$this->t('daily_totals')} WHERE date IN ({$in})", $days), 'date');
      $daily  = $this->og->handler('analytics:daily-stats');
      foreach ($closed as $day) {
        if ($first !== null && (string) $day >= $first) {
          $daily->aggregate((string) $day);
          $made++;
        }
      }
    }
    if (function_exists('update_post_meta')) {
      $this->og->handler('analytics:post-views')->rebuild();
    }
    return $made;
  }

  private function eraseQueue(array $rules): int {
    $collector = $this->collector();
    $track     = $this->og->load('handler', 'analytics:track');
    $dir       = $this->og->storage($track::QUEUE);
    $removed   = 0;
    foreach (array_merge($this->og->file->files($dir, 'tracking-*.jsonl'), $this->og->file->files($dir, 'tracking-*.processing')) as $file) {
      $keep = [];
      $lines = explode("\n", (string) $this->og->file->read($file, ''));
      foreach ($lines as $line) {
        if ($line === '') {
          continue;
        }
        $ip = (string) ((json_decode($line, true) ?: [])['ip'] ?? '');
        $hit = false;
        foreach ($rules as $rule) {
          if ($ip !== '' && $collector::ipMatches($ip, $rule)) {
            $hit = true;
            break;
          }
        }
        if ($hit) {
          $removed++;
        } else {
          $keep[] = $line;
        }
      }
      if (count($keep) !== count(array_filter($lines, fn ($l) => $l !== ''))) {
        $this->og->file->write($file, $keep ? implode("\n", $keep) . "\n" : '');
      }
    }
    return $removed;
  }

  private function collector(): string {
    require_once $this->og->appDir('extensions/analytics/lib/Collector.php');
    return \OnlygrowAnalytics\App\Analytics\Lib\Collector::class;
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

