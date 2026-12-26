<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class RecorderHandler implements OgAware {
  use OgAwareTrait;

  private array $views = [];
  private array $events = [];
  private array $lastPending = [];
  private array $heartbeats = [];
  private array $sessionDelta = [];
  private array $seen = [];
  private array $left = [];
  private array $plugins = [];
  private array $sessions = [];
  private array $excluded = [];

  public function apply(array $line): string {
    if (($line['action'] ?? '') === 'excluded') {
      return $this->exclude((string) ($line['reason'] ?? ''), (int) ($line['timestamp'] ?? 0));
    }
    $token = (string) ($line['session_token'] ?? '');
    if (($line['action'] ?? '') === 'leave') {
      if ($token === '' || empty($line['timestamp'])) {
        return 'skipped';
      }
      $this->left[$token] = max($this->left[$token] ?? 0, (int) $line['timestamp']);
      return 'leave';
    }
    if ($token !== '' && !empty($line['timestamp'])) {
      $this->seen[$token] = max($this->seen[$token] ?? 0, (int) $line['timestamp']);
    }
    return match ($line['action'] ?? '') {
      'pageview'  => $this->pageview($line),
      'heartbeat' => $this->heartbeat($line),
      'event'     => $this->event($line),
      'plugin'    => $this->plugin($line),
      default     => 'skipped',
    };
  }

  public function pending(): int {
    return count($this->views) + count($this->events) + count($this->plugins);
  }

  private function exclude(string $reason, int $ts): string {
    require_once $this->og->appDir('extensions/analytics/lib/Collector.php');
    if ($ts <= 0 || !in_array($reason, \OnlygrowAnalytics\App\Analytics\Lib\Collector::REASONS, true)) {
      return 'skipped';
    }
    $day = (new \DateTimeImmutable('@' . $ts))->setTimezone($this->og->helper('analytics:time')->dayZone())->format('Y-m-d');
    $this->excluded[$day][$reason] = ($this->excluded[$day][$reason] ?? 0) + 1;
    return 'excluded';
  }

  private function flushExcluded(): void {
    if (!$this->excluded) {
      return;
    }
    $binds = [];
    foreach ($this->excluded as $day => $reasons) {
      foreach ($reasons as $reason => $n) {
        array_push($binds, $day, $reason, $n);
      }
    }
    $this->og->db->raw(
      "INSERT INTO {$this->t('daily_excluded')} (date, reason, views) VALUES "
      . implode(', ', array_fill(0, intdiv(count($binds), 3), '(?, ?, ?)'))
      . ' ON DUPLICATE KEY UPDATE views = views + VALUES(views)',
      $binds
    );
    $this->excluded = [];
  }

  public function flush(): void {
    $this->og->handler('analytics:session')->flush();
    $now = $this->og->date->toMysql();
    $this->applyHeartbeats();
    if ($this->views) {
      $binds = [];
      foreach ($this->views as $v) {
        array_push($binds, $v['visitor_id'], $v['session_id'], $v['view_token'], $v['resource_id'], $v['referrer_id'], $v['from_id'],
          $v['viewed_at'], $v['view_duration'], $v['viewport'], $v['page_status'], $v['flag'], $now);
      }
      $this->og->db->raw(
        "INSERT INTO {$this->t('views')} (visitor_id, session_id, view_token, resource_id, referrer_id, from_resource_id, viewed_at, view_duration, viewport, page_status, flag, created_at) VALUES "
        . implode(', ', array_fill(0, count($this->views), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')),
        $binds
      );
      $perPost = [];
      $flags   = $this->og->helper('analytics:flag');
      foreach ($this->views as $v) {
        if ($v['post_id'] > 0 && ($v['flag'] === 0 || !$flags->excluded())) {
          $perPost[$v['post_id']] = ($perPost[$v['post_id']] ?? 0) + 1;
        }
      }
      if ($perPost) {
        $this->og->handler('analytics:post-views')->increment($perPost);
      }
    }
    if ($this->events) {
      $binds = [];
      foreach ($this->events as $e) {
        array_push($binds, $e['session_id'], $e['visitor_id'], $e['view_token'], $e['session_id'],
          $e['event_type'], $e['event_data'], $e['occurred_at'], $now);
      }
      $this->og->db->raw(
        "INSERT INTO {$this->t('events')} (session_id, visitor_id, view_id, event_type, event_data, occurred_at, created_at) VALUES "
        . implode(', ', array_fill(0, count($this->events),
          "(?, ?, (SELECT id FROM {$this->t('views')} WHERE view_token = ? AND session_id = ? LIMIT 1), ?, ?, ?, ?)")),
        $binds
      );
    }
    $this->flushPlugins();
    $this->flushExcluded();
    $this->updateCase('sessions', 'duration = duration + {case}, updated_at = ?', 'id', '?',
      array_map(static fn ($d) => [$d], $this->sessionDelta), [$now]);
    $this->updateCase('sessions', "last_seen_at = GREATEST(COALESCE(last_seen_at, '1000-01-01 00:00:00'), {case})", 'session_token', '?',
      array_map(fn ($ts) => [$this->og->date->toMysql('@' . $ts)], $this->seen));
    if ($this->left) {
      $settings = $this->og->helper('analytics:settings');
      $back     = max(1, (int) $settings->get('online_seconds')) - max(0, (int) $settings->get('online_leave_seconds'));
      $this->updateCase('sessions', 'last_seen_at = {case}', 'session_token', 'IF(last_seen_at <= ?, ?, last_seen_at)',
        array_map(fn ($ts) => [$this->og->date->toMysql('@' . $ts), $this->og->date->toMysql('@' . ($ts - $back))], $this->left));
    }
    $this->views        = [];
    $this->events       = [];
    $this->plugins      = [];
    $this->lastPending  = [];
    $this->sessionDelta = [];
    $this->seen         = [];
    $this->left         = [];
  }

  private function applyHeartbeats(): void {
    $byToken = [];
    foreach ($this->heartbeats as $key => $duration) {
      [$kind, $token] = explode(':', $key, 2);
      if ($kind === 'v') {
        $byToken[$token] = $duration;
        continue;
      }
      $row = $this->og->db->raw("
          SELECT v.id, v.view_duration, v.session_id FROM {$this->t('views')} v
          JOIN {$this->t('sessions')} s ON s.id = v.session_id
          WHERE s.session_token = ? ORDER BY v.viewed_at DESC, v.id DESC LIMIT 1
        ", [$token]);
      if ($row && $duration > (int) $row[0]['view_duration']) {
        $this->og->db->raw("UPDATE {$this->t('views')} SET view_duration = ? WHERE id = ?", [$duration, (int) $row[0]['id']]);
        $sid = (int) $row[0]['session_id'];
        $this->sessionDelta[$sid] = ($this->sessionDelta[$sid] ?? 0) + $duration - (int) $row[0]['view_duration'];
      }
    }
    $set  = [];
    $done = [];
    foreach (array_chunk(array_map('strval', array_keys($byToken)), 300) as $chunk) {
      $rows = $this->og->db->raw(
        "SELECT id, view_token, view_duration, session_id FROM {$this->t('views')} WHERE view_token IN (" . implode(', ', array_fill(0, count($chunk), '?')) . ')',
        $chunk
      );
      foreach ($rows as $r) {
        $token = (string) $r['view_token'];
        if (!isset($byToken[$token]) || isset($done[$token])) {
          continue;
        }
        $done[$token] = true;
        $delta = $byToken[$token] - (int) $r['view_duration'];
        if ($delta > 0) {
          $set[(int) $r['id']] = [$byToken[$token]];
          $this->sessionDelta[(int) $r['session_id']] = ($this->sessionDelta[(int) $r['session_id']] ?? 0) + $delta;
        }
      }
    }
    $this->updateCase('views', 'view_duration = {case}', 'id', '?', $set);
    $this->heartbeats = [];
  }

  private function updateCase(string $table, string $set, string $col, string $then, array $map, array $tail = []): void {
    foreach (array_chunk($map, 300, true) as $chunk) {
      $case  = [];
      $binds = [];
      $keys  = [];
      foreach ($chunk as $key => $vals) {
        $key    = $col === 'id' ? (int) $key : (string) $key;
        $case[] = "WHEN ? THEN {$then}";
        array_push($binds, $key, ...$vals);
        $keys[] = $key;
      }
      $this->og->db->raw(
        "UPDATE {$this->t($table)} SET " . str_replace('{case}', "CASE {$col} " . implode(' ', $case) . ' END', $set)
        . " WHERE {$col} IN (" . implode(', ', array_fill(0, count($keys), '?')) . ')',
        array_merge($binds, $tail, $keys)
      );
    }
  }

  private function viewKey(array $d): string {
    return !empty($d['view_token']) ? 'v:' . $d['view_token'] : 's:' . ($d['session_token'] ?? '');
  }

  private function pageview(array $d): string {
    if (empty($d['visitor_token']) || empty($d['session_token']) || empty($d['url'])) {
      return 'skipped';
    }
    $at        = $this->og->date->toMysql('@' . (int) $d['timestamp']);
    $sessions  = $this->og->handler('analytics:session');
    if ($sessions->excluded($d)) {
      return $this->exclude('country', (int) $d['timestamp']);
    }
    $resources = $this->og->handler('analytics:resource');
    if (empty($d['flag']) && !empty($d['user_agent']) && $this->og->handler('analytics:bot-list')->match((string) $d['user_agent']) !== null) {
      $d['flag'] = 2;
    }
    $visitorId = $sessions->visitor($d['visitor_token'], $at, (int) ($d['flag'] ?? 0));
    $sessionId = $sessions->session($visitorId, $d, $at);

    if (!empty($d['device_profile'])) {
      $resources->deviceProfile($d['visitor_token'], $d['device_profile']);
    }

    $resourceId = $resources->resource($resources->normalizeUrl($d['url']), $d['title'] ?? null);
    [$referrerId, $fromId] = [null, null];
    if (!empty($d['referrer'])) {
      $refHost = $this->og->url->domain((string) $d['referrer']);
      if ($refHost && $refHost === $this->og->url->domain((string) $d['url'])) {
        $from   = $resources->normalizeUrl((string) $d['referrer']);
        $fromId = $from !== $resources->normalizeUrl((string) $d['url']) ? $resources->resource($from, null) : null;
      } elseif ($refHost) {
        $referrerId = $resources->referrer((string) $d['referrer']);
      }
    }
    $this->views[] = [
      'visitor_id'    => $visitorId,
      'session_id'    => $sessionId,
      'view_token'    => ($d['view_token'] ?? '') ?: null,
      'resource_id'   => $resourceId,
      'referrer_id'   => $referrerId,
      'from_id'       => $fromId,
      'post_id'       => $resources->postId($resourceId),
      'viewed_at'     => $at,
      'view_duration' => 0,
      'viewport'      => $d['viewport'] ?? null,
      'page_status'   => $d['page_status'] ?? 200,
      'flag'          => $sessions->flagOf((string) $d['session_token']),
    ];
    $this->lastPending[$this->viewKey($d)] = array_key_last($this->views);
    return 'pageview';
  }

  private function heartbeat(array $d): string {
    $duration = (int) ($d['duration'] ?? 0);
    if (empty($d['session_token']) && empty($d['view_token'])) {
      return 'skipped';
    }
    if ($this->og->handler('analytics:session')->wasExcluded((string) ($d['session_token'] ?? ''))) {
      return 'skipped';
    }
    $key = $this->viewKey($d);
    if (isset($this->lastPending[$key])) {
      $i     = $this->lastPending[$key];
      $delta = max(0, $duration - $this->views[$i]['view_duration']);
      $this->views[$i]['view_duration'] = max($this->views[$i]['view_duration'], $duration);
      if ($delta > 0) {
        $this->sessionDelta[$this->views[$i]['session_id']] = ($this->sessionDelta[$this->views[$i]['session_id']] ?? 0) + $delta;
      }
    } else {
      $this->heartbeats[$key] = max($this->heartbeats[$key] ?? 0, $duration);
    }
    return 'heartbeat';
  }

  private function event(array $d): string {
    $session = $this->session($d['session_token'] ?? '');
    if (!$session || empty($d['event_type'])) {
      return 'skipped';
    }
    $this->events[] = [
      'session_id'  => (int) $session['id'],
      'visitor_id'  => (int) $session['visitor_id'],
      'view_token'  => ($d['view_token'] ?? '') ?: null,
      'event_type'  => $d['event_type'],
      'event_data'  => json_encode($d['event_data'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
      'occurred_at' => $this->og->date->toMysql('@' . (int) $d['timestamp']),
    ];
    return 'event';
  }

  private function plugin(array $d): string {
    $slug    = $d['plugin_slug'] ?? '';
    $action  = $d['plugin_action'] ?? '';
    $session = $this->session($d['session_token'] ?? '');
    if (!$session || $slug === '' || $action === '') {
      return 'skipped';
    }
    $this->plugins[] = [
      'session_id' => (int) $session['id'],
      'view_token' => ($d['view_token'] ?? '') ?: null,
      'slug'       => $slug,
      'action'     => $action,
      'data'       => !empty($d['plugin_data']) ? json_encode($d['plugin_data'], JSON_UNESCAPED_UNICODE) : null,
    ];
    return 'event';
  }

  private function flushPlugins(): void {
    if (!$this->plugins) {
      return;
    }
    $views  = $this->t('views');
    $byTok  = [];
    $tokens = array_values(array_unique(array_filter(array_column($this->plugins, 'view_token'))));
    foreach (array_chunk($tokens, 500) as $chunk) {
      foreach ($this->og->db->raw(
        "SELECT id, view_token, session_id, viewed_at FROM {$views} WHERE view_token IN (" . implode(', ', array_fill(0, count($chunk), '?')) . ')',
        $chunk
      ) as $r) {
        $byTok[$r['view_token']] = $r;
      }
    }
    $lastBySession = [];
    $rows          = [];
    $now           = $this->og->date->toMysql();
    foreach ($this->plugins as $p) {
      if ($p['view_token'] !== null) {
        $view = $byTok[$p['view_token']] ?? null;
        if (!$view || (int) $view['session_id'] !== $p['session_id']) {
          continue;
        }
      } else {
        $view = $lastBySession[$p['session_id']] ??= ($this->og->db->raw(
          "SELECT id, session_id, viewed_at FROM {$views} WHERE session_id = ? ORDER BY viewed_at DESC, id DESC LIMIT 1", [$p['session_id']]
        )[0] ?? null);
        if (!$view) {
          continue;
        }
      }
      $isView = $p['action'] === 'view';
      $row    = [(int) $view['id'], $p['session_id'], $p['slug'], $p['action'], $p['data'], $isView ? $view['viewed_at'] : $now];
      if ($isView) {
        $rows['v' . $row[0] . "\x1f" . $p['slug'] . "\x1f" . $p['data']] = $row;
      } else {
        $rows[] = $row;
      }
    }
    $shown = array_unique(array_column(array_filter($rows, fn ($r) => $r[3] === 'view'), 0));
    foreach (array_chunk($shown, 500) as $chunk) {
      foreach ($this->og->db->raw(
        "SELECT view_id, plugin_slug, action_data FROM {$this->t('view_plugins')} WHERE action = 'view' AND view_id IN (" . implode(', ', array_fill(0, count($chunk), '?')) . ')',
        $chunk
      ) as $r) {
        $data = $r['action_data'] === null ? null : json_encode(json_decode((string) $r['action_data'], true), JSON_UNESCAPED_UNICODE);
        unset($rows['v' . $r['view_id'] . "\x1f" . $r['plugin_slug'] . "\x1f" . $data]);
      }
    }
    foreach (array_chunk(array_values($rows), 200) as $chunk) {
      $this->og->db->raw(
        "INSERT INTO {$this->t('view_plugins')} (view_id, session_id, plugin_slug, action, action_data, created_at) VALUES "
        . implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?)')),
        array_merge(...$chunk)
      );
    }
  }

  private function session(string $token): ?array {
    if ($token === '') {
      return null;
    }
    if (isset($this->sessions[$token])) {
      return $this->sessions[$token];
    }
    $row = $this->og->db->raw("SELECT id, visitor_id FROM {$this->t('sessions')} WHERE session_token = ?", [$token]);
    return $row ? $this->sessions[$token] = $row[0] : null;
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

