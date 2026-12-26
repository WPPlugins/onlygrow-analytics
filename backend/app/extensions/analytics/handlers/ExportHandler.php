<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class ExportHandler implements OgAware {
  use OgAwareTrait;

  public const SETS = ['daily', 'hourly', 'pages', 'sources', 'countries', 'devices', 'visits'];
  private const MAX = 50000;

  public function run(string $set, string $from, string $to): array {
    $set  = in_array($set, self::SETS, true) ? $set : 'daily';
    $ok   = static fn (string $d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
    $to   = $ok($to) ? $to : gmdate('Y-m-d');
    $from = $ok($from) ? $from : gmdate('Y-m-d', strtotime($to . ' -29 days'));
    if ($from > $to) {
      [$from, $to] = [$to, $from];
    }
    $t     = fn (string $n) => $this->og->db->prefixFor('app') . $n;
    $clean = fn (string $a) => $this->og->helper('analytics:flag')->clean($a);
    $max   = self::MAX;
    $seg   = $this->og->handler('analytics:segment');
    if ($seg->active() || $seg->hasRows() || in_array($set, ['visits', 'hourly'], true)) {
      [$head, $rows] = $this->filtered($set, $from, $to);
      return $this->csv($set, $from, $to, $head, $rows);
    }
    [$head, $rows] = match ($set) {
      'daily' => [['date', 'views', 'visits', 'visitors', 'new_visitors', 'bounces', 'avg_duration_s'], $this->og->db->raw("
        SELECT d.date, SUM(d.views), SUM(d.visits), SUM(d.visitors), SUM(d.new_visitors), SUM(d.bounces),
          ROUND(SUM(d.duration) / GREATEST(SUM(d.visits), 1))
        FROM {$t('daily_totals')} d WHERE d.date BETWEEN ? AND ?{$clean('d')} GROUP BY d.date ORDER BY d.date LIMIT {$max}", [$from, $to])],
      'pages' => [['url', 'title', 'views', 'visits', 'entries', 'exits', 'bounces', 'not_found'], $this->og->db->raw("
        SELECT r.url, r.title, SUM(d.views) AS v, SUM(d.visits), SUM(d.entries), SUM(d.exits), SUM(d.bounces), SUM(d.not_found)
        FROM {$t('daily_pages')} d JOIN {$t('resources')} r ON r.id = d.resource_id
        WHERE d.date BETWEEN ? AND ?{$clean('d')} GROUP BY d.resource_id, r.url, r.title ORDER BY v DESC LIMIT {$max}", [$from, $to])],
      'sources' => [['channel', 'source', 'visits', 'views', 'bounces'], $this->og->db->raw("
        SELECT d.channel, d.source, SUM(d.visits) AS v, SUM(d.views), SUM(d.bounces)
        FROM {$t('daily_sources')} d WHERE d.date BETWEEN ? AND ?{$clean('d')} GROUP BY d.channel, d.source ORDER BY v DESC LIMIT {$max}", [$from, $to])],
      'countries' => [['country', 'region', 'city', 'visits', 'views'], $this->og->db->raw("
        SELECT d.country_code, d.region, d.city, SUM(d.visits) AS v, SUM(d.views)
        FROM {$t('daily_geo')} d WHERE d.date BETWEEN ? AND ?{$clean('d')} GROUP BY d.country_code, d.region, d.city ORDER BY v DESC LIMIT {$max}", [$from, $to])],
      'devices' => [['device_type', 'browser', 'os', 'visits', 'views'], $this->og->db->raw("
        SELECT d.device_type, d.browser, d.os, SUM(d.visits) AS v, SUM(d.views)
        FROM {$t('daily_devices')} d WHERE d.date BETWEEN ? AND ?{$clean('d')} GROUP BY d.device_type, d.browser, d.os ORDER BY v DESC LIMIT {$max}", [$from, $to])],
      'visits' => [['started_utc', 'country', 'city', 'device_type', 'browser', 'os', 'landing_page', 'referrer', 'utm_source', 'utm_medium', 'utm_campaign', 'pages', 'duration_s', 'bounce'], $this->og->db->raw("
        SELECT s.started_at, g.country_code, g.city, dv.device_type, dv.browser, dv.os, r.url, rf.domain, s.utm_source, s.utm_medium, s.utm_campaign,
          s.pageviews, s.duration, s.is_bounce
        FROM {$t('sessions')} s
          LEFT JOIN {$t('geolocations')} g ON g.id = s.geo_id
          LEFT JOIN {$t('devices')} dv ON dv.id = s.device_id
          LEFT JOIN {$t('resources')} r ON r.id = s.landing_resource_id
          LEFT JOIN {$t('referrers')} rf ON rf.id = s.referrer_id
        WHERE s.started_at >= ? AND s.started_at < ?{$clean('s')} ORDER BY s.started_at LIMIT {$max}", [$from . ' 00:00:00', gmdate('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00'])],
    };
    return $this->csv($set, $from, $to, $head, $rows);
  }

  private function csv(string $set, string $from, string $to, array $head, array $rows): array {
    $line = static fn (array $cells) => implode(',', array_map(static function ($v) {
      $v = (string) $v;
      return preg_match('/[",\r\n]/', $v) ? '"' . str_replace('"', '""', $v) . '"' : $v;
    }, $cells)) . "\r\n";
    $csv = "\xEF\xBB\xBF" . $line($head);
    foreach ($rows as $row) {
      $csv .= $line(array_values($row));
    }
    return ['filename' => "og-analytics-{$set}-{$from}_{$to}.csv", 'rows' => count($rows), 'csv' => $csv];
  }

  private function filtered(string $set, string $from, string $to): array {
    $tz    = $this->og->helper('analytics:time')->viewZone();
    $utc   = new \DateTimeZone('UTC');
    $now   = new \DateTimeImmutable('now', $utc);
    $start = new \DateTimeImmutable($from . ' 00:00:00', $tz);
    $end   = (new \DateTimeImmutable($to . ' 00:00:00', $tz))->modify('+1 day');
    $end   = $end > $now ? $now : $end;
    $lo    = $start->setTimezone($utc)->format('Y-m-d H:i:s');
    $hi    = $end->setTimezone($utc)->format('Y-m-d H:i:s');
    $seg   = $this->og->handler('analytics:segment');
    $flag  = $this->og->helper('analytics:flag');
    $t     = fn (string $n) => $this->og->db->prefixFor('app') . $n;
    $max   = self::MAX;
    $sess  = "{$t('sessions')} s";
    $ws    = "s.started_at >= ? AND s.started_at < ?{$flag->clean('s')}{$seg->on('sessions', 's')}";
    $wv    = "v.viewed_at >= ? AND v.viewed_at < ?{$flag->clean('v')}{$seg->on('views', 'v')}";
    $range = [$lo, $hi];
    $keep  = static fn (array $rows, string $kind, callable $as) => array_values(array_filter($rows, static fn ($r) => $seg->keep($as($r), $kind)));

    if ($set === 'daily') {
      $days = [];
      for ($d = $start; $d < $end; $d = $d->modify('+1 day')) {
        $days[$d->format('Y-m-d')] = ['date' => $d->format('Y-m-d'), 'views' => 0, 'visits' => 0, 'visitors' => 0, 'new' => 0, 'bounces' => 0, 'duration' => 0];
      }
      $local = static fn (string $h) => (new \DateTimeImmutable($h . ':00:00', $utc))->setTimezone($tz)->format('Y-m-d');
      foreach ($this->og->db->raw("SELECT LEFT(s.started_at, 13) AS h, COUNT(*) AS n, SUM(s.is_bounce) AS b, SUM(s.duration) AS du
        FROM {$sess} WHERE {$ws} GROUP BY h", $range) as $r) {
        $k = $local($r['h']);
        if (isset($days[$k])) {
          $days[$k]['visits'] += (int) $r['n'];
          $days[$k]['bounces'] += (int) $r['b'];
          $days[$k]['duration'] += (int) $r['du'];
        }
      }
      foreach ($this->og->db->raw("SELECT LEFT(v.viewed_at, 13) AS h, COUNT(*) AS n FROM {$t('views')} v WHERE {$wv} GROUP BY h", $range) as $r) {
        $k = $local($r['h']);
        if (isset($days[$k])) {
          $days[$k]['views'] += (int) $r['n'];
        }
      }
      foreach ($days as $k => &$row) {
        $dlo = (new \DateTimeImmutable($k . ' 00:00:00', $tz))->setTimezone($utc)->format('Y-m-d H:i:s');
        $dhi = (new \DateTimeImmutable($k . ' 00:00:00', $tz))->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
        $u = $this->og->db->raw("SELECT COUNT(DISTINCT s.visitor_id) AS n,
            COUNT(DISTINCT CASE WHEN vi.first_seen_at >= ? AND vi.first_seen_at < ? THEN s.visitor_id END) AS first
          FROM {$sess} JOIN {$t('visitors')} vi ON vi.id = s.visitor_id
          WHERE s.started_at >= ? AND s.started_at < ?{$flag->clean('s')}{$seg->on('sessions', 's')}", [$dlo, $dhi, $dlo, $dhi])[0] ?? [];
        $row['visitors'] = (int) ($u['n'] ?? 0);
        $row['new'] = (int) ($u['first'] ?? 0);
      }
      unset($row);
      $rows = array_map(static fn ($r) => [$r['date'], $r['views'], $r['visits'], $r['visitors'], $r['new'], $r['bounces'],
        (int) round($r['duration'] / max($r['visits'], 1))], array_values($days));
      return [['date', 'views', 'visits', 'visitors', 'new_visitors', 'bounces', 'avg_duration_s'], $rows];
    }

    if ($set === 'hourly') {
      $hours = [];
      for ($h = $start->setTimezone($utc)->setTime((int) $start->setTimezone($utc)->format('G'), 0); $h < $end; $h = $h->modify('+1 hour')) {
        $hours[$h->format('Y-m-d H')] = ['at' => $h->setTimezone($tz)->format('Y-m-d H:i'), 'views' => 0, 'visits' => 0, 'visitors' => 0,
          'new' => 0, 'bounces' => 0, 'duration' => 0];
      }
      foreach ($this->og->db->raw("SELECT LEFT(s.started_at, 13) AS h, COUNT(*) AS n, SUM(s.is_bounce) AS b, SUM(s.duration) AS du,
          COUNT(DISTINCT s.visitor_id) AS u, COUNT(DISTINCT CASE WHEN LEFT(vi.first_seen_at, 13) = LEFT(s.started_at, 13) THEN s.visitor_id END) AS f
        FROM {$sess} JOIN {$t('visitors')} vi ON vi.id = s.visitor_id WHERE {$ws} GROUP BY h", $range) as $r) {
        if (isset($hours[$r['h']])) {
          $hours[$r['h']] = ['visits' => (int) $r['n'], 'bounces' => (int) $r['b'], 'duration' => (int) $r['du'], 'visitors' => (int) $r['u'],
            'new' => (int) $r['f']] + $hours[$r['h']];
        }
      }
      foreach ($this->og->db->raw("SELECT LEFT(v.viewed_at, 13) AS h, COUNT(*) AS n FROM {$t('views')} v WHERE {$wv} GROUP BY h", $range) as $r) {
        if (isset($hours[$r['h']])) {
          $hours[$r['h']]['views'] = (int) $r['n'];
        }
      }
      $rows = array_map(static fn ($r) => [$r['at'], $r['views'], $r['visits'], $r['visitors'], $r['new'], $r['bounces'],
        (int) round($r['duration'] / max($r['visits'], 1))], array_slice(array_values($hours), 0, $max));
      return [['hour', 'views', 'visits', 'visitors', 'new_visitors', 'bounces', 'avg_duration_s'], $rows];
    }

    if ($set === 'pages') {
      $pages = [];
      $add = static function (array &$pages, $k, array $vals) {
        $pages[$k] = array_merge($pages[$k] ?? ['views' => 0, 'visits' => 0, 'entries' => 0, 'exits' => 0, 'bounces' => 0, 'nf' => 0, 'duration' => 0], $vals);
      };
      foreach ($this->og->db->raw("SELECT v.resource_id AS k, COUNT(*) AS views, COUNT(DISTINCT v.session_id) AS visits,
          SUM(v.page_status IN (404, 410)) AS nf, COALESCE(SUM(v.view_duration), 0) AS duration
        FROM {$t('views')} v WHERE {$wv} GROUP BY v.resource_id", $range) as $r) {
        $add($pages, $r['k'], ['views' => (int) $r['views'], 'visits' => (int) $r['visits'], 'nf' => (int) $r['nf'], 'duration' => (int) $r['duration']]);
      }
      foreach ($this->og->db->raw("SELECT s.landing_resource_id AS k, COUNT(*) AS entries, SUM(s.is_bounce) AS bounces
        FROM {$sess} WHERE {$ws} AND s.landing_resource_id IS NOT NULL GROUP BY s.landing_resource_id", $range) as $r) {
        $add($pages, $r['k'], ['entries' => (int) $r['entries'], 'bounces' => (int) $r['bounces']]);
      }
      foreach ($this->og->db->raw("SELECT v.resource_id AS k, COUNT(*) AS exits FROM {$t('views')} v
        JOIN (SELECT MAX(lv.id) AS id FROM {$t('views')} lv JOIN {$sess} ON s.id = lv.session_id WHERE {$ws} GROUP BY lv.session_id) x
          ON x.id = v.id GROUP BY v.resource_id", $range) as $r) {
        $add($pages, $r['k'], ['exits' => (int) $r['exits']]);
      }
      $ids = array_map('intval', array_keys($pages));
      $res = [];
      foreach (array_chunk($ids, 1000) as $chunk) {
        foreach ($this->og->db->raw("SELECT id, url, title FROM {$t('resources')} WHERE id IN (" . implode(',', $chunk) . ')') as $r) {
          $res[(int) $r['id']] = $r;
        }
      }
      uasort($pages, static fn ($a, $b) => $b['views'] <=> $a['views']);
      $rows = [];
      foreach ($pages as $id => $p) {
        if (!isset($res[(int) $id]) || !$seg->keep(['n' => $p['visits']] + $p, 'pages')) {
          continue;
        }
        $rows[] = [$res[(int) $id]['url'], $res[(int) $id]['title'], $p['views'], $p['visits'], $p['entries'], $p['exits'], $p['bounces'], $p['nf']];
        if (count($rows) >= $max) {
          break;
        }
      }
      return [['url', 'title', 'views', 'visits', 'entries', 'exits', 'bounces', 'not_found'], $rows];
    }

    if ($set === 'visits') {
      return [['started_utc', 'country', 'city', 'device_type', 'browser', 'os', 'landing_page', 'referrer', 'utm_source', 'utm_medium', 'utm_campaign', 'pages', 'duration_s', 'bounce'], $this->og->db->raw("
        SELECT s.started_at, g.country_code, g.city, dv.device_type, dv.browser, dv.os, r.url, rf.domain, s.utm_source, s.utm_medium, s.utm_campaign,
          s.pageviews, s.duration, s.is_bounce
        FROM {$sess}
          LEFT JOIN {$t('geolocations')} g ON g.id = s.geo_id
          LEFT JOIN {$t('devices')} dv ON dv.id = s.device_id
          LEFT JOIN {$t('resources')} r ON r.id = s.landing_resource_id
          LEFT JOIN {$t('referrers')} rf ON rf.id = s.referrer_id
        WHERE {$ws} ORDER BY s.started_at LIMIT {$max}", $range)];
    }

    $sums = 'COUNT(*) AS n, SUM(s.pageviews) AS views, SUM(s.is_bounce) AS bounces, SUM(s.duration) AS duration';
    [$head, $rows] = match ($set) {
      'sources' => (function () use ($sess, $ws, $range, $sums, $t, $max) {
        $sh = $this->og->helper('analytics:source');
        [$c, $cp] = $sh->channelSql();
        [$so, $sp] = $sh->sourceSql();
        return [['channel', 'source', 'visits', 'views', 'bounces'], $this->og->db->raw("SELECT ({$c}) AS a, ({$so}) AS b, {$sums}
          FROM {$sess} LEFT JOIN {$t('referrers')} r ON r.id = s.referrer_id WHERE {$ws} GROUP BY a, b ORDER BY n DESC LIMIT {$max}",
          array_merge($cp, $sp, $range))];
      })(),
      'countries' => [['country', 'region', 'city', 'visits', 'views'], $this->og->db->raw("SELECT g.country_code AS a, g.region AS b, g.city AS c, {$sums}
        FROM {$sess} LEFT JOIN {$t('geolocations')} g ON g.id = s.geo_id WHERE {$ws} GROUP BY a, b, c ORDER BY n DESC LIMIT {$max}", $range)],
      default => [['device_type', 'browser', 'os', 'visits', 'views'], $this->og->db->raw("SELECT dv.device_type AS a, dv.browser AS b, dv.os AS c, {$sums}
        FROM {$sess} LEFT JOIN {$t('devices')} dv ON dv.id = s.device_id WHERE {$ws} GROUP BY a, b, c ORDER BY n DESC LIMIT {$max}", $range)],
    };
    $rows = $keep($rows, 'sessions', static fn ($r) => ['n' => (int) $r['n'], 'views' => (int) $r['views'], 'bounces' => (int) $r['bounces'], 'duration' => (int) $r['duration']]);
    return [$head, array_map(static fn ($r) => $set === 'sources'
      ? [$r['a'], $r['b'], $r['n'], $r['views'], $r['bounces']]
      : [$r['a'], $r['b'], $r['c'], $r['n'], $r['views']], $rows)];
  }
}

