<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class PostViewsHandler implements OgAware {
  use OgAwareTrait;

  public const META  = '_onlygrow_views';
  private const READY = 'post_views_ready';
  private const BATCH = 300;

  public function postIdForUrl(string $url): ?int {
    if (!Og::isWordPress() || !function_exists('url_to_postid')) {
      return null;
    }
    $path = untrailingslashit((string) wp_parse_url($url, PHP_URL_PATH));
    $home = untrailingslashit((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
    if ($path === $home && !wp_parse_url($url, PHP_URL_QUERY)) {
      return get_option('show_on_front') === 'page' ? (int) get_option('page_on_front') : 0;
    }
    return (int) url_to_postid($url);
  }

  public function increment(array $perPost): void {
    if (!Og::isWordPress()) {
      return;
    }
    foreach ($perPost as $postId => $n) {
      $postId = (int) $postId;
      if ($postId > 0 && $n > 0) {
        update_post_meta($postId, self::META, (int) get_post_meta($postId, self::META, true) + (int) $n);
      }
    }
  }

  public function run(bool $force = false): array {
    if (!Og::isWordPress()) {
      return ['skipped' => 'sin WordPress'];
    }
    $t    = $this->og->db->prefixFor('app') . 'resources';
    $rows = $this->og->db->raw("SELECT id, url FROM {$t} WHERE post_id IS NULL ORDER BY id LIMIT " . self::BATCH);
    if ($rows) {
      $case  = [];
      $binds = [];
      foreach ($rows as $row) {
        $case[] = 'WHEN ? THEN ?';
        array_push($binds, (int) $row['id'], (int) $this->postIdForUrl((string) $row['url']));
      }
      $ids = array_map(fn ($r) => (int) $r['id'], $rows);
      $this->og->db->raw(
        "UPDATE {$t} SET post_id = CASE id " . implode(' ', $case) . ' END WHERE id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')',
        array_merge($binds, $ids)
      );
    }
    $done = ['resolved' => count($rows)];
    $state = $this->og->helper('analytics:state');
    if (count($rows) < self::BATCH && ($force || !$state->get(self::READY))) {
      $done['rebuilt'] = $this->rebuild();
      $state->set(self::READY, $this->og->date->toMysql());
    }
    return $done;
  }

  public function lastDays(array $postIds, int $days = 14): array {
    $postIds = array_values(array_unique(array_filter(array_map('intval', $postIds))));
    if (!$postIds || !Og::isWordPress()) {
      return [];
    }
    $tz    = $this->og->helper('analytics:time')->viewZone();
    $end   = (new \DateTimeImmutable('tomorrow', $tz));
    $start = $end->modify('-' . $days . ' days');
    $empty = [];
    for ($d = $start; $d < $end; $d = $d->modify('+1 day')) {
      $empty[$d->format('Y-m-d')] = 0;
    }
    $out = array_fill_keys($postIds, $empty);

    $p      = $this->og->db->prefixFor('app');
    $clean  = fn (string $a) => $this->og->helper('analytics:flag')->clean($a);
    $pin    = implode(', ', array_fill(0, count($postIds), '?'));
    $ranges = $this->og->handler('analytics:range');
    $range  = $ranges->split($start, $end);
    if ($range['days']) {
      [$in, $binds] = $ranges->inDays($range['days']);
      foreach ($this->og->db->raw("
        SELECT r.post_id, d.date, SUM(d.views) AS n
        FROM {$p}daily_pages d JOIN {$p}resources r ON r.id = d.resource_id
        WHERE r.post_id IN ({$pin}) AND d.date IN ({$in}){$clean('d')}
        GROUP BY r.post_id, d.date
      ", array_merge($postIds, $binds)) as $row) {
        $out[(int) $row['post_id']][(string) $row['date']] += (int) $row['n'];
      }
    }
    $utc = new \DateTimeZone('UTC');
    foreach ($range['detail'] as [$from, $to]) {
      foreach ($this->og->db->raw("
        SELECT r.post_id, LEFT(v.viewed_at, 13) AS h, COUNT(*) AS n
        FROM {$p}views v JOIN {$p}resources r ON r.id = v.resource_id
        WHERE r.post_id IN ({$pin}) AND v.viewed_at >= ? AND v.viewed_at < ?{$clean('v')}
        GROUP BY r.post_id, h
      ", array_merge($postIds, [$from, $to])) as $row) {
        $day = (new \DateTimeImmutable($row['h'] . ':00:00', $utc))->setTimezone($tz)->format('Y-m-d');
        if (isset($out[(int) $row['post_id']][$day])) {
          $out[(int) $row['post_id']][$day] += (int) $row['n'];
        }
      }
    }
    $today = (new \DateTimeImmutable('now', $tz))->format('Y-m-d');
    foreach ($this->og->handler('analytics:pending')->viewsByPost() as $postId => $n) {
      if (isset($out[$postId][$today])) {
        $out[$postId][$today] += $n;
      }
    }
    return $out;
  }

  public function chart(int $postId, int $days = 15): array {
    $tz    = $this->og->helper('analytics:time')->viewZone();
    $end   = new \DateTimeImmutable('tomorrow', $tz);
    $start = $end->modify('-' . $days . ' days');
    $points = [];
    for ($d = $start; $d < $end; $d = $d->modify('+1 day')) {
      $points[$d->format('Y-m-d')] = ['t' => $d->format('Y-m-d'), 'views' => 0, 'visits' => 0, 'first' => 0];
    }
    $total = $postId > 0 && Og::isWordPress() ? (int) get_post_meta($postId, self::META, true) : 0;
    if ($postId <= 0 || !Og::isWordPress()) {
      return ['unit' => 'day', 'tz' => $tz->getName(), 'total' => 0, 'points' => array_values($points)];
    }

    $p      = $this->og->db->prefixFor('app');
    $flags  = $this->og->helper('analytics:flag');
    $ranges = $this->og->handler('analytics:range');
    $range  = $ranges->split($start, $end);
    $utc    = new \DateTimeZone('UTC');
    $local  = fn (string $h) => (new \DateTimeImmutable($h . ':00:00', $utc))->setTimezone($tz)->format('Y-m-d');

    if ($range['days']) {
      [$in, $binds] = $ranges->inDays($range['days']);
      foreach ($this->og->db->raw("
        SELECT d.date, SUM(d.views) AS views, SUM(d.visits) AS visits
        FROM {$p}daily_pages d JOIN {$p}resources r ON r.id = d.resource_id
        WHERE r.post_id = ? AND d.date IN ({$in}){$flags->clean('d')}
        GROUP BY d.date
      ", array_merge([$postId], $binds)) as $row) {
        if (isset($points[(string) $row['date']])) {
          $points[(string) $row['date']]['views']  += (int) $row['views'];
          $points[(string) $row['date']]['visits'] += (int) $row['visits'];
        }
      }
    }
    foreach ($range['detail'] as [$from, $to]) {
      $seen = [];
      foreach ($this->og->db->raw("
        SELECT v.session_id, LEFT(v.viewed_at, 13) AS h, COUNT(*) AS n
        FROM {$p}views v JOIN {$p}resources r ON r.id = v.resource_id
        WHERE r.post_id = ? AND v.viewed_at >= ? AND v.viewed_at < ?{$flags->clean('v')}
        GROUP BY v.session_id, h
      ", [$postId, $from, $to]) as $row) {
        $day = $local((string) $row['h']);
        if (!isset($points[$day])) {
          continue;
        }
        $points[$day]['views'] += (int) $row['n'];
        if (!isset($seen[$day][$row['session_id']])) {
          $seen[$day][$row['session_id']] = true;
          $points[$day]['visits']++;
        }
      }
    }
    $first = [];
    foreach ($this->og->db->raw("
      SELECT v.visitor_id, LEFT(v.viewed_at, 13) AS h, LEFT(vi.first_seen_at, 13) AS fh
      FROM {$p}views v
      JOIN {$p}resources r ON r.id = v.resource_id
      JOIN {$p}visitors vi ON vi.id = v.visitor_id
      WHERE r.post_id = ? AND v.viewed_at >= ? AND v.viewed_at < ? AND vi.first_seen_at >= ?{$flags->clean('v')}
      GROUP BY v.visitor_id, h, fh
    ", [$postId, $range['from'], $range['to'], $range['from']]) as $row) {
      $day = $local((string) $row['h']);
      if (isset($points[$day]) && $local((string) $row['fh']) === $day) {
        $first[$day][(int) $row['visitor_id']] = true;
      }
    }
    foreach ($first as $day => $set) {
      $points[$day]['first'] = count($set);
    }
    $pending = $this->og->handler('analytics:pending')->viewsByPost()[$postId] ?? 0;
    $today   = (new \DateTimeImmutable('now', $tz))->format('Y-m-d');
    if ($pending && isset($points[$today])) {
      $points[$today]['views'] += $pending;
    }
    return ['unit' => 'day', 'tz' => $tz->getName(), 'total' => $total + $pending, 'points' => array_values($points)];
  }

  public function rebuild(): int {
    $p    = $this->og->db->prefixFor('app');
    $last = $this->og->db->raw("SELECT MAX(date) AS d FROM {$p}daily_totals")[0]['d'] ?? null;
    $from = $last
      ? $this->og->helper('analytics:time')->dayBounds($last)[1]
      : '1970-01-01 00:00:00';
    $rows = $this->og->db->raw("
      SELECT r.post_id, SUM(x.n) AS total FROM (
        SELECT resource_id, SUM(views) AS n FROM {$p}daily_pages WHERE 1 = 1{$this->og->helper('analytics:flag')->clean()} GROUP BY resource_id
        UNION ALL
        SELECT resource_id, COUNT(*) AS n FROM {$p}views WHERE viewed_at >= ?{$this->og->helper('analytics:flag')->clean()} GROUP BY resource_id
      ) x
      JOIN {$p}resources r ON r.id = x.resource_id
      WHERE r.post_id > 0
      GROUP BY r.post_id
    ", [$from]);

    delete_post_meta_by_key(self::META);
    foreach ($rows as $row) {
      update_post_meta((int) $row['post_id'], self::META, (int) $row['total']);
    }
    return count($rows);
  }
}

