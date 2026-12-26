<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class StatsHandler implements OgAware {
  use OgAwareTrait;

  public const PERIODS = ['today' => 0, 'd7' => 7, 'd15' => 15];
  public const RANGE_MAX_DAYS = 366;

  private bool $dbZoned = false;

  private function zone(): \DateTimeZone {
    $time = $this->og->helper('analytics:time');
    if (!$this->dbZoned) {
      $time->applyToDb();
      $this->dbZoned = true;
    }
    return $time->viewZone();
  }

  private function bounds(string $period): array {
    [$start, $last] = $this->span($period);
    $now = (new \DateTimeImmutable('now', $this->zone()))->modify('+1 second');
    $end = $now < $last ? $now : $last;
    return [$start, $end, $end->modify('-1 second')];
  }

  private function span(string $period): array {
    $range = $this->range($period);
    if ($range) {
      return $range;
    }
    $today = (new \DateTimeImmutable('now', $this->zone()))->setTime(0, 0);
    $days  = max(1, self::PERIODS[$period]);
    return [$today->modify('-' . ($days - 1) . ' days'), $today->modify('+1 day'), $days];
  }

  private function range(string $period): ?array {
    if (!preg_match('/^(\d{4}-\d{2}-\d{2})_(\d{4}-\d{2}-\d{2})$/', $period, $m)) {
      return null;
    }
    $tz    = $this->zone();
    $from  = \DateTimeImmutable::createFromFormat('!Y-m-d', $m[1], $tz);
    $to    = \DateTimeImmutable::createFromFormat('!Y-m-d', $m[2], $tz);
    $today = (new \DateTimeImmutable('now', $tz))->setTime(0, 0);
    if (!$from || !$to || $from->format('Y-m-d') !== $m[1] || $to->format('Y-m-d') !== $m[2] || $to < $from || $from > $today) {
      return null;
    }
    $to   = $to > $today ? $today : $to;
    $days = (int) $from->diff($to)->days + 1;
    return $days <= self::RANGE_MAX_DAYS ? [$from, $to->modify('+1 day'), $days] : null;
  }

  private function period(string $period): string {
    return isset(self::PERIODS[$period]) || $this->range($period) ? $period : array_key_first(self::PERIODS);
  }

  public function chart(string $period, bool $unique = false): array {
    $period = $this->period($period);
    $tz     = $this->zone();
    $now    = new \DateTimeImmutable('now', $tz);
    [$start, $end, $days] = $this->span($period);
    $hours  = $days === 1;
    $unit   = $hours ? 'hour' : $this->chartUnit($start, $days);
    $fmt    = $hours ? 'Y-m-d H' : 'Y-m-d';
    $step   = $hours ? '+1 hour' : '+1 day';

    $points = [];
    for ($t = $start; $t < $end; $t = $t->modify($step)) {
      $empty = $t > $now ? null : 0;
      $points[$t->format($fmt)] = ['t' => $t->format($fmt), 'views' => $empty, 'visits' => $empty, 'first' => $empty, 'dur' => null, 'bounce' => null, 'online' => $empty]
        + ($unique ? ['unique' => $empty] : []);
    }
    $acc = [];

    $range = $this->og->handler('analytics:range')->split($start, $end);
    if (!$hours && $range['days']) {
      [$in, $binds] = $this->og->handler('analytics:range')->inDays($range['days']);
      foreach ($this->og->db->raw(
        "SELECT date, SUM(views) AS views, SUM(visits) AS visits, SUM(new_visitors) AS new_visitors, SUM(bounces) AS bounces, SUM(duration) AS duration,
         SUM(visitors) AS visitors
         FROM {$this->t('daily_totals')} WHERE date IN ({$in}){$this->clean()} GROUP BY date", $binds
      ) as $row) {
        $key = (string) $row['date'];
        if (isset($points[$key]) && $points[$key]['views'] !== null) {
          $points[$key]['views']  += (int) $row['views'];
          $points[$key]['visits'] += (int) $row['visits'];
          $points[$key]['first']  += (int) $row['new_visitors'];
          if ($unique) {
            $points[$key]['unique'] += (int) $row['visitors'];
          }
          $acc[$key] = [(int) $row['duration'], (int) $row['visits'], (int) $row['bounces']];
        }
      }
    }
    $detail = $hours ? [[$range['from'], $range['to']]] : $range['detail'];
    $utc    = new \DateTimeZone('UTC');
    $kind   = ['views' => 'views', 'visits' => 'sessions', 'first' => 'visitors'];
    $series = [
      'views'  => [$this->t('views'), 'viewed_at'],
      'visits' => [$this->t('sessions'), 'started_at'],
      'first'  => [$this->t('visitors'), 'first_seen_at'],
    ];
    foreach ($detail as [$from, $to]) {
      foreach ($series as $key => [$table, $col]) {
        foreach ($this->og->db->raw(
          "SELECT LEFT({$col}, 13) AS h, COUNT(*) AS n FROM {$table} WHERE {$col} >= ? AND {$col} < ?{$this->clean()}{$this->seg($kind[$key])} GROUP BY h", [$from, $to]
        ) as $row) {
          $local = (new \DateTimeImmutable($row['h'] . ':00:00', $utc))->setTimezone($tz)->format($fmt);
          if (isset($points[$local]) && $points[$local][$key] !== null) {
            $points[$local][$key] += (int) $row['n'];
          }
        }
      }
      foreach ($this->og->db->raw("
        SELECT LEFT(started_at, 13) AS h, SUM(duration) AS s, COUNT(*) AS n, SUM(is_bounce) AS b
        FROM {$this->t('sessions')} WHERE started_at >= ? AND started_at < ?{$this->clean()}{$this->seg('sessions')} GROUP BY h
      ", [$from, $to]) as $row) {
        $local = (new \DateTimeImmutable($row['h'] . ':00:00', $utc))->setTimezone($tz)->format($fmt);
        $acc[$local] = [
          ($acc[$local][0] ?? 0) + (int) $row['s'],
          ($acc[$local][1] ?? 0) + (int) $row['n'],
          ($acc[$local][2] ?? 0) + (int) $row['b'],
        ];
      }
    }
    if ($unique && ($hours || $unit === 'day')) {
      $this->uniquePoints($points, $detail, $hours, $tz, $fmt);
    }
    $pending = $this->og->handler('analytics:pending');
    if ($pending->has($range['from'], $range['to'])) {
      $ph = $pending->hourly($range['from'], $range['to']);
      foreach (['views', 'visits', 'first'] as $key) {
        foreach ($ph[$key] as $h => $n) {
          $local = (new \DateTimeImmutable($h . ':00:00', $utc))->setTimezone($tz)->format($fmt);
          if (isset($points[$local]) && $points[$local][$key] !== null) {
            $points[$local][$key] += $n;
          }
        }
      }
      if ($unique) {
        $seen = [];
        foreach ($ph['unique'] as $h => $tokens) {
          $local = (new \DateTimeImmutable($h . ':00:00', $utc))->setTimezone($tz)->format($fmt);
          foreach ($tokens as $tok => $_) {
            if (isset($points[$local]) && $points[$local]['unique'] !== null && !isset($seen[$local][$tok])) {
              $seen[$local][$tok] = true;
              $points[$local]['unique']++;
            }
          }
        }
      }
      foreach ($ph['dur'] as $h => [$sum, $n]) {
        $local = (new \DateTimeImmutable($h . ':00:00', $utc))->setTimezone($tz)->format($fmt);
        $acc[$local] = [($acc[$local][0] ?? 0) + $sum, ($acc[$local][1] ?? 0) + $n, $acc[$local][2] ?? 0];
      }
    }
    $all  = !$this->og->helper('analytics:flag')->excluded();
    $peak = function (string $key, int $n) use (&$points): void {
      if (isset($points[$key]) && $points[$key]['online'] !== null) {
        $points[$key]['online'] = max($points[$key]['online'], $n);
      }
    };
    if (!$hours && $range['days']) {
      [$in, $binds] = $this->og->handler('analytics:range')->inDays($range['days']);
      $col          = $all ? 'peak_all' : 'peak';
      foreach ($this->og->db->raw("SELECT date, MAX({$col}) AS p FROM {$this->t('daily_online')} WHERE date IN ({$in}) GROUP BY date", $binds) as $row) {
        $peak((string) $row['date'], (int) $row['p']);
      }
    }
    $online = $this->og->handler('analytics:online-peak');
    foreach ($detail as [$from, $to]) {
      foreach ($online->hourly($from, $to, $tz) as $h => [$human, $any]) {
        $peak($hours ? $h : substr($h, 0, 10), $all ? $any : $human);
      }
    }
    $peak($now->format($fmt), $this->online()['online']);

    if ($unit === 'week' || $unit === 'month') {
      [$points, $acc] = $this->groupPoints($points, $acc, $unit, $unique, $tz);
    }

    foreach ($acc as $key => [$sum, $n, $bounces]) {
      if (isset($points[$key]) && $points[$key]['views'] !== null && $n > 0) {
        $points[$key]['dur']    = (int) round($sum / $n);
        $points[$key]['bounce'] = round($bounces / $n * 100, 1);
      }
    }

    return ['period' => $period, 'unit' => $unit, 'tz' => $tz->getName(), 'points' => array_values($points)];
  }

  private function chartUnit(\DateTimeImmutable $start, int $days): string {
    $settings = $this->og->helper('analytics:settings');
    $max = max(1, (int) $settings->get('chart_max_bars'));
    if ($days <= $max) {
      return 'day';
    }
    $shift = ((int) $start->format('w') - $settings->weekStart() + 7) % 7;
    return (int) ceil(($days + $shift) / 7) <= $max ? 'week' : 'month';
  }

  private function bucketOf(string $day, string $unit, int $weekStart): string {
    $d = new \DateTimeImmutable($day);
    if ($unit === 'month') {
      return $d->format('Y-m-01');
    }
    return $d->modify('-' . (((int) $d->format('w') - $weekStart + 7) % 7) . ' days')->format('Y-m-d');
  }

  private function groupPoints(array $points, array $acc, string $unit, bool $unique, \DateTimeZone $tz): array {
    $ws   = $this->og->helper('analytics:settings')->weekStart();
    $out  = [];
    $oacc = [];
    $add  = static fn ($a, $b) => $a === null ? $b : ($b === null ? $a : $a + $b);
    foreach ($points as $day => $p) {
      $b = $this->bucketOf((string) $day, $unit, $ws);
      if (!isset($out[$b])) {
        $out[$b] = ['t' => (string) $day, 'end' => (string) $day, 'days' => 0, 'views' => null, 'visits' => null, 'first' => null,
          'dur' => null, 'bounce' => null, 'online' => null] + ($unique ? ['unique' => null] : []);
      }
      $o = &$out[$b];
      $o['end'] = (string) $day;
      $o['days']++;
      foreach (['views', 'visits', 'first'] + ($unique ? [3 => 'unique'] : []) as $k) {
        $o[$k] = $add($o[$k], $p[$k]);
      }
      $o['online'] = $p['online'] === null ? $o['online'] : max((int) $o['online'], (int) $p['online']);
      unset($o);
      if (isset($acc[$day])) {
        $oacc[$b] = [($oacc[$b][0] ?? 0) + $acc[$day][0], ($oacc[$b][1] ?? 0) + $acc[$day][1], ($oacc[$b][2] ?? 0) + $acc[$day][2]];
      }
    }
    $utc    = new \DateTimeZone('UTC');
    $now    = new \DateTimeImmutable('now', $tz);
    $cutoff = $now->setTime(0, 0)->modify('-' . max(1, (int) $this->og->helper('analytics:settings')->get('raw_retention_days')) . ' days');
    $seg    = $this->og->handler('analytics:segment')->active();
    foreach ($out as $b => &$o) {
      $first = new \DateTimeImmutable($o['t'], $tz);
      $full  = $unit === 'week' ? 7 : (int) $first->format('t');
      $o['partial'] = $o['days'] < $full || new \DateTimeImmutable($o['end'], $tz) >= $now->setTime(0, 0);
      if ($unique && $o['unique'] !== null && !$seg && $first < $cutoff && $unit === 'month' && !$o['partial']) {
        $m = $this->og->db->raw(
          "SELECT SUM(visitors) AS n FROM {$this->t('monthly_visitors')} WHERE month = ? AND dim = 'site'{$this->clean()}", [$first->format('Y-m-01')]
        )[0]['n'] ?? null;
        if ($m !== null) {
          $o['unique'] = (int) $m;
        }
      }
      if ($unique && $o['unique'] !== null && ($seg || $first >= $cutoff)) {
        $lo = $first->setTimezone($utc)->format('Y-m-d H:i:s');
        $hi = (new \DateTimeImmutable($o['end'], $tz))->modify('+1 day');
        $hi = ($hi > $now ? $now : $hi)->setTimezone($utc)->format('Y-m-d H:i:s');
        $o['unique'] = (int) ($this->og->db->raw(
          "SELECT COUNT(DISTINCT visitor_id) AS n FROM {$this->t('sessions')} WHERE started_at >= ? AND started_at < ?{$this->clean()}{$this->seg('sessions')}", [$lo, $hi]
        )[0]['n'] ?? 0);
      }
      unset($o['days']);
    }
    unset($o);
    return [$out, $oacc];
  }

  private function uniquePoints(array &$points, array $detail, bool $hours, \DateTimeZone $tz, string $fmt): void {
    $utc = new \DateTimeZone('UTC');
    foreach ($detail as [$from, $to]) {
      if ($hours) {
        foreach ($this->og->db->raw(
          "SELECT LEFT(started_at, 13) AS h, COUNT(DISTINCT visitor_id) AS n FROM {$this->t('sessions')}
           WHERE started_at >= ? AND started_at < ?{$this->clean()}{$this->seg('sessions')} GROUP BY h", [$from, $to]
        ) as $row) {
          $local = (new \DateTimeImmutable($row['h'] . ':00:00', $utc))->setTimezone($tz)->format($fmt);
          if (isset($points[$local]) && $points[$local]['unique'] !== null) {
            $points[$local]['unique'] += (int) $row['n'];
          }
        }
        continue;
      }
      $day = (new \DateTimeImmutable($from, $utc))->setTimezone($tz)->setTime(0, 0);
      $last = new \DateTimeImmutable($to, $utc);
      for (; $day < $last; $day = $day->modify('+1 day')) {
        $lo = max($from, $day->setTimezone($utc)->format('Y-m-d H:i:s'));
        $hi = min($to, $day->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'));
        $key = $day->format('Y-m-d');
        if ($lo >= $hi || !isset($points[$key]) || $points[$key]['unique'] === null) {
          continue;
        }
        $points[$key]['unique'] += (int) ($this->og->db->raw(
          "SELECT COUNT(DISTINCT visitor_id) AS n FROM {$this->t('sessions')} WHERE started_at >= ? AND started_at < ?{$this->clean()}{$this->seg('sessions')}", [$lo, $hi]
        )[0]['n'] ?? 0);
      }
    }
  }

  public function window(string $period): array {
    $period = $this->period($period);
    [$start, $end] = $this->bounds($period);
    $utc = new \DateTimeZone('UTC');
    return ['period' => $period, 'from' => $start->setTimezone($utc)->format('Y-m-d H:i:s'), 'to' => $end->setTimezone($utc)->format('Y-m-d H:i:s')];
  }

  public function ranges(string $period): array {
    $period = $this->period($period);
    [$start, $end] = $this->bounds($period);
    $shift = '-' . $this->span($period)[2] . ' days';
    $split = $this->og->handler('analytics:range');
    return ['period' => $period, 'range' => $split->split($start, $end), 'prev' => $split->split($start->modify($shift), $end->modify($shift))];
  }

  public function summary(string $period): array {
    $period = $this->period($period);
    [$start, $end, $now] = $this->bounds($period);
    $days = $this->span($period)[2];

    $cur = $this->totals($start, $end);
    $shift = '-' . $days . ' days';
    $prev  = $this->totals($start->modify($shift), $end->modify($shift));
    $change = [];
    $cur['returning']  = max(0, $cur['unique'] - $cur['first']);
    $prev['returning'] = max(0, $prev['unique'] - $prev['first']);
    foreach (['views', 'visits', 'unique', 'first', 'returning', 'avg_duration', 'pages_per_visit', 'bounce_rate'] as $k) {
      $change[$k] = $prev[$k] > 0 ? round(($cur[$k] - $prev[$k]) / $prev[$k] * 100, 1) : null;
    }

    return [
      'period'          => $period,
      'from'            => $start->format('Y-m-d'),
      'to'              => $now->format('Y-m-d'),
      'views'           => $cur['views'],
      'visits'          => $cur['visits'],
      'unique'          => $cur['unique'],
      'first'           => $cur['first'],
      'first_pct'       => $cur['visits'] ? round($cur['first'] / $cur['visits'] * 100, 1) : 0.0,
      'first_upct'      => $cur['unique'] ? round($cur['first'] / $cur['unique'] * 100, 1) : 0.0,
      'returning'       => $cur['returning'],
      'returning_upct'  => $cur['unique'] ? round($cur['returning'] / $cur['unique'] * 100, 1) : 0.0,
      'avg_duration'    => (int) round($cur['avg_duration']),
      'pages_per_visit' => $cur['pages_per_visit'],
      'bounce_rate'     => $cur['bounce_rate'],
      'online'          => $this->online()['online'],
      'previous'        => $prev,
      'change'          => $change,
    ];
  }

  private function totals(\DateTimeImmutable $start, \DateTimeImmutable $end): array {
    $range = $this->og->handler('analytics:range')->split($start, $end);
    $c     = ['views' => 0, 'visits' => 0, 'first' => 0, 'bounces' => 0, 'duration' => 0];

    if ($range['days']) {
      [$in, $binds] = $this->og->handler('analytics:range')->inDays($range['days']);
      $row = $this->og->db->raw("
        SELECT SUM(views) AS views, SUM(visits) AS visits, SUM(new_visitors) AS first, SUM(bounces) AS bounces, SUM(duration) AS duration
        FROM {$this->t('daily_totals')} WHERE date IN ({$in}){$this->clean()}
      ", $binds)[0] ?? [];
      foreach ($c as $k => $v) {
        $c[$k] += (int) ($row[$k] ?? 0);
      }
    }
    foreach ($range['detail'] as [$from, $to]) {
      $c['views'] += (int) ($this->og->db->raw(
        "SELECT COUNT(*) AS n FROM {$this->t('views')} WHERE viewed_at >= ? AND viewed_at < ?{$this->clean()}{$this->seg('views')}", [$from, $to]
      )[0]['n'] ?? 0);
      $row = $this->og->db->raw("
        SELECT COUNT(*) AS visits, COALESCE(SUM(s.is_bounce), 0) AS bounces, COALESCE(SUM(s.duration), 0) AS duration,
               COUNT(DISTINCT CASE WHEN v.first_seen_at >= ? AND v.first_seen_at < ? THEN s.visitor_id END) AS first
        FROM {$this->t('sessions')} s JOIN {$this->t('visitors')} v ON v.id = s.visitor_id
        WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')}
      ", [$from, $to, $from, $to])[0] ?? [];
      foreach (['visits', 'bounces', 'duration', 'first'] as $k) {
        $c[$k] += (int) ($row[$k] ?? 0);
      }
    }
    $unique = (int) ($this->og->db->raw(
      "SELECT COUNT(DISTINCT visitor_id) AS n FROM {$this->t('sessions')} WHERE started_at >= ? AND started_at < ?{$this->clean()}{$this->seg('sessions')}",
      [$range['from'], $range['to']]
    )[0]['n'] ?? 0);
    $pending = $this->og->handler('analytics:pending');
    if ($pending->has($range['from'], $range['to'])) {
      foreach ($pending->totals($range['from'], $range['to']) as $k => $v) {
        $c[$k] += $v;
      }
      $unique += $pending->uniqueExtra($range['from'], $range['to']);
    }

    return [
      'views'           => $c['views'],
      'visits'          => $c['visits'],
      'unique'          => $unique,
      'bounce_rate'     => $c['visits'] ? round($c['bounces'] / $c['visits'] * 100, 1) : 0.0,
      'first'           => $c['first'],
      'avg_duration'    => $c['visits'] ? $c['duration'] / $c['visits'] : 0.0,
      'pages_per_visit' => $c['visits'] ? round($c['views'] / $c['visits'], 2) : 0.0,
    ];
  }

  public function compare(): array {
    $today = (new \DateTimeImmutable('now', $this->zone()))->setTime(0, 0);
    $now   = (new \DateTimeImmutable('now', $this->zone()))->modify('+1 second');
    $pct   = static fn (int $c, int $p) => $p > 0 ? round(($c - $p) / $p * 100, 1) : null;
    $rows  = [];
    foreach (['today' => [0, 1, true], 'yesterday' => [1, 1, false], 'd7' => [6, 7, true], 'd30' => [29, 30, true], 'd365' => [364, 365, true]]
      as $key => [$back, $days, $live]) {
      $start = $today->modify("-{$back} days");
      $end   = $live ? $now : $start->modify("+{$days} days");
      $cur   = $this->counts($start, $end);
      $prev  = $this->counts($start->modify("-{$days} days"), $end->modify("-{$days} days"));
      $rows[] = ['key' => $key, 'visits' => $cur['visits'], 'views' => $cur['views'], 'prev_visits' => $prev['visits'], 'prev_views' => $prev['views'],
        'g_visits' => $pct($cur['visits'], $prev['visits']), 'g_views' => $pct($cur['views'], $prev['views'])];
    }
    return ['rows' => $rows];
  }

  public function times(string $period): array {
    $period = $this->period($period);
    [$start, $end] = $this->bounds($period);
    $zone  = $this->zone();
    $utc   = new \DateTimeZone('UTC');
    $rows  = $this->og->db->raw("SELECT DATE_FORMAT(s.started_at, '%Y-%m-%d %H') AS h, COUNT(*) AS visits, COALESCE(SUM(s.pageviews), 0) AS views
      FROM {$this->t('sessions')} s WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY h",
      [$start->setTimezone($utc)->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s')]);
    $hours = array_fill(0, 24, ['visits' => 0, 'views' => 0]);
    $week  = array_fill(0, 7, ['visits' => 0, 'views' => 0]);
    $grid  = array_fill(0, 7, array_fill(0, 24, 0));
    foreach ($rows as $r) {
      $at = (new \DateTimeImmutable($r['h'] . ':00:00', $utc))->setTimezone($zone);
      $h  = (int) $at->format('G');
      $d  = (int) $at->format('w');
      $hours[$h]['visits'] += (int) $r['visits'];
      $hours[$h]['views']  += (int) $r['views'];
      $week[$d]['visits']  += (int) $r['visits'];
      $week[$d]['views']   += (int) $r['views'];
      $grid[$d][$h]        += (int) $r['visits'];
    }
    $count = array_fill(0, 7, 0);
    for ($day = $start->setTime(0, 0); $day < $end; $day = $day->modify('+1 day')) {
      $count[(int) $day->format('w')]++;
    }
    $days = max(1, array_sum($count));
    $avg  = static fn (array $x, int $n) => ['visits' => round($x['visits'] / max(1, $n), 1), 'views' => round($x['views'] / max(1, $n), 1)];
    return [
      'period'   => $period,
      'days'     => $days,
      'hours'    => array_map(static fn ($x) => $avg($x, $days), $hours),
      'weekdays' => array_map(static fn ($x, $n) => $avg($x, $n) + ['days' => $n], $week, $count),
      'grid'     => $grid,
    ];
  }

  private function counts(\DateTimeImmutable $start, \DateTimeImmutable $end): array {
    $range = $this->og->handler('analytics:range')->split($start, $end);
    $c     = ['views' => 0, 'visits' => 0];
    if ($range['days']) {
      [$in, $binds] = $this->og->handler('analytics:range')->inDays($range['days']);
      $row = $this->og->db->raw("SELECT SUM(views) AS views, SUM(visits) AS visits FROM {$this->t('daily_totals')} WHERE date IN ({$in}){$this->clean()}", $binds)[0] ?? [];
      $c['views']  += (int) ($row['views'] ?? 0);
      $c['visits'] += (int) ($row['visits'] ?? 0);
    }
    foreach ($range['detail'] as [$from, $to]) {
      $c['views'] += (int) ($this->og->db->raw(
        "SELECT COUNT(*) AS n FROM {$this->t('views')} WHERE viewed_at >= ? AND viewed_at < ?{$this->clean()}{$this->seg('views')}", [$from, $to]
      )[0]['n'] ?? 0);
      $c['visits'] += (int) ($this->og->db->raw(
        "SELECT COUNT(*) AS n FROM {$this->t('sessions')} WHERE started_at >= ? AND started_at < ?{$this->clean()}{$this->seg('sessions')}", [$from, $to]
      )[0]['n'] ?? 0);
    }
    $pending = $this->og->handler('analytics:pending');
    if ($pending->has($range['from'], $range['to'])) {
      $p = $pending->totals($range['from'], $range['to']);
      $c['views']  += (int) ($p['views'] ?? 0);
      $c['visits'] += (int) ($p['visits'] ?? 0);
    }
    return $c;
  }

  private function visits(array $range): int {
    $n = 0;
    if ($range['days']) {
      [$in, $binds] = $this->og->handler('analytics:range')->inDays($range['days']);
      $n += (int) ($this->og->db->raw("SELECT SUM(visits) AS n FROM {$this->t('daily_totals')} WHERE date IN ({$in}){$this->clean()}", $binds)[0]['n'] ?? 0);
    }
    foreach ($range['detail'] as [$from, $to]) {
      $n += (int) ($this->og->db->raw(
        "SELECT COUNT(*) AS n FROM {$this->t('sessions')} WHERE started_at >= ? AND started_at < ?{$this->clean()}{$this->seg('sessions')}", [$from, $to]
      )[0]['n'] ?? 0);
    }
    return $n + $this->og->handler('analytics:pending')->totals($range['from'], $range['to'])['visits'];
  }

  private function notFound(array $range): int {
    $n = 0;
    if ($range['days']) {
      [$in, $binds] = $this->og->handler('analytics:range')->inDays($range['days']);
      $n += (int) ($this->og->db->raw("SELECT SUM(not_found) AS n FROM {$this->t('daily_pages')} WHERE date IN ({$in}){$this->clean()}", $binds)[0]['n'] ?? 0);
    }
    foreach ($range['detail'] as [$from, $to]) {
      $n += (int) ($this->og->db->raw(
        "SELECT COUNT(*) AS n FROM {$this->t('views')} WHERE viewed_at >= ? AND viewed_at < ? AND page_status IN (404, 410){$this->clean()}{$this->seg('views')}", [$from, $to]
      )[0]['n'] ?? 0);
    }
    return $n + array_sum(array_column($this->og->handler('analytics:pending')->pages('notfound', $range['from'], $range['to']), 'n'));
  }

  private function merged(array $range, callable $summary, callable $detail, int $limit, ?callable $pending = null, int $page = 0, array $sum = [],
                          ?callable $sortBy = null, string $dir = 'desc'): array {
    $out  = [];
    $rows = [];
    if ($range['days']) {
      $rows[] = $summary(...$this->og->handler('analytics:range')->inDays($range['days']));
    }
    foreach ($range['detail'] as [$from, $to]) {
      $rows[] = $detail($from, $to);
    }
    if ($pending !== null && $this->og->handler('analytics:pending')->has($range['from'], $range['to'])) {
      $rows[] = $pending($range['from'], $range['to']);
    }
    foreach ($rows as $set) {
      foreach ($set as $row) {
        $k = (string) $row['k'];
        if (isset($out[$k])) {
          $out[$k]['n'] += (int) $row['n'];
          foreach ($sum as $m) {
            $out[$k][$m] += (int) ($row[$m] ?? 0);
          }
        } else {
          $out[$k] = ['n' => (int) $row['n']] + $row;
          foreach ($sum as $m) {
            $out[$k][$m] = (int) ($row[$m] ?? 0);
          }
        }
      }
    }
    $out = array_filter($out, fn (array $r) => $r['n'] > 0);
    if ($this->wantVisitors && $this->uniq !== null) {
      $u = [];
      foreach (($this->uniq)($range['from'], $range['to']) as $r) {
        $u[(string) $r['k']] = (int) $r['u'];
      }
      foreach ($out as $k => &$r) {
        $r['visitors'] = $u[(string) $k] ?? 0;
      }
      unset($r);
    }
    $this->uniq = null;
    if ($this->growthRange !== null) {
      $prev = [];
      $gr   = $this->growthRange;
      $sets = $gr['days'] ? [$summary(...$this->og->handler('analytics:range')->inDays($gr['days']))] : [];
      foreach ($gr['detail'] as [$f, $t]) {
        $sets[] = $detail($f, $t);
      }
      foreach ($sets as $set) {
        foreach ($set as $row) {
          $k = (string) $row['k'];
          $prev[$k][0] = ($prev[$k][0] ?? 0) + (int) $row['n'];
          $prev[$k][1] = ($prev[$k][1] ?? 0) + (int) ($row['views'] ?? 0);
        }
      }
      $pct = fn (int $now, int $was): ?float => $was > 0 ? round(($now - $was) / $was * 100, 1) : null;
      foreach ($out as $k => &$r) {
        [$pn, $pv] = $prev[(string) $k] ?? [0, 0];
        $r['p_n']      = $pn;
        $r['p_views']  = $pv;
        $r['g_visits'] = $pct((int) $r['n'], $pn);
        $r['g_views']  = array_key_exists('views', $r) ? $pct((int) $r['views'], $pv) : null;
      }
      unset($r);
    }
    $this->growthRange = null;
    $seg = $this->og->handler('analytics:segment');
    $out = array_filter($out, fn (array $r) => $seg->keep($r, $this->rowKind));
    if ($sortBy !== null) {
      $m = $dir === 'asc' ? 1 : -1;
      usort($out, function (array $a, array $b) use ($sortBy, $m) {
        $x = $sortBy($a);
        $y = $sortBy($b);
        if ($x === null || $y === null) {
          return ($x === null) <=> ($y === null) ?: $b['n'] <=> $a['n'];
        }
        return $m * ($x <=> $y) ?: $b['n'] <=> $a['n'] ?: strcmp((string) $a['k'], (string) $b['k']);
      });
    } else {
      usort($out, fn (array $a, array $b) => $b['n'] <=> $a['n'] ?: strcmp((string) $a['k'], (string) $b['k']));
    }
    $this->found = count($out);
    return array_slice($out, $page > 0 ? ($this->lastPage($limit, $page) - 1) * $limit : 0, $limit);
  }

  private int $found = 0;

  private bool $wantVisitors = false;
  private $uniq = null;

  public function withVisitors(bool $on): self {
    $this->wantVisitors = $on;
    return $this;
  }

  private function visitorsOf(array $row): array {
    $out = array_key_exists('visitors', $row) ? ['visitors' => (int) $row['visitors']] : [];
    if (array_key_exists('g_visits', $row)) {
      $out += ['g_visits' => $row['g_visits'], 'g_views' => $row['g_views'], 'p_n' => (int) $row['p_n'], 'p_views' => (int) $row['p_views']];
    }
    return $out;
  }

  private bool $wantGrowth = false;
  private ?array $growthRange = null;

  public function withGrowth(bool $on): self {
    $this->wantGrowth = $on;
    return $this;
  }

  private function prepGrowth(string $period, \DateTimeImmutable $start, \DateTimeImmutable $end): void {
    $shift = '-' . $this->span($period)[2] . ' days';
    $this->growthRange = $this->wantGrowth
      ? $this->og->handler('analytics:range')->split($start->modify($shift), $end->modify($shift)) : null;
  }

  public const GROWTH_MIN = 5;
  public static function sortGrowthVisits(array $r): ?float { return ($r['p_n'] ?? 0) >= self::GROWTH_MIN ? $r['g_visits'] : null; }
  public static function sortGrowthViews(array $r): ?float { return ($r['p_views'] ?? 0) >= self::GROWTH_MIN ? $r['g_views'] : null; }

  private string $rowKind = 'sessions';

  private function needCols(bool $cols, string $kind): bool {
    $this->rowKind = $kind;
    return $cols || $this->og->handler('analytics:segment')->rowSums();
  }

  private function lastPage(int $limit, int $page): int {
    return min($page, max(1, (int) ceil($this->found / $limit)));
  }

  private function colsSql(bool $cols, bool $detail): string {
    if (!$cols) {
      return '';
    }
    return $detail
      ? ', COALESCE(SUM(s.pageviews), 0) AS views, COALESCE(SUM(s.is_bounce), 0) AS bounces, COALESCE(SUM(s.duration), 0) AS duration'
      : ', SUM(views) AS views, SUM(bounces) AS bounces, SUM(duration) AS duration';
  }

  private function colsOf(array $row, bool $cols): array {
    return $cols ? array_map('intval', array_intersect_key($row, array_flip(self::SESSION_COLS))) : [];
  }

  private function paged(array $res, int $page, int $limit): array {
    if ($page < 1) {
      return $res;
    }
    return ['visits' => $res['total'], 'total' => $this->found, 'per_page' => $limit,
            'current_page' => $this->lastPage($limit, $page), 'last_page' => max(1, (int) ceil($this->found / $limit))] + $res;
  }

  private function deviceModels(string $period, int $limit, string $q, int $page): array {
    $w     = $this->window($period);
    $limit = max(1, min(self::PAGE_LIMIT_MAX, $limit));
    $q     = trim($q);
    $like  = mb_strlen($q) >= 2 ? '%' . addcslashes(mb_strtolower($q), '%_\\') . '%' : null;
    $rows  = $this->og->db->raw("
      SELECT TRIM(CONCAT(COALESCE(d.brand, ''), ' ', COALESCE(d.model, ''))) AS k, COUNT(*) AS n
      FROM {$this->t('sessions')} s JOIN {$this->t('devices')} d ON d.id = s.device_id
      WHERE s.started_at >= ? AND s.started_at < ? AND (d.brand <> '' OR d.model <> ''){$this->clean('s')}{$this->seg('sessions', 's')}
      GROUP BY k" . ($like !== null ? ' HAVING LOWER(k) LIKE ?' : '') . ' ORDER BY n DESC, k',
      array_merge([$w['from'], $w['to']], $like !== null ? [$like] : [])
    );
    $this->found = count($rows);
    $slice = array_slice($rows, $page > 0 ? ($page - 1) * $limit : 0, $limit);
    $out   = array_map(static fn ($r) => ['key' => (string) $r['k'], 'n' => (int) $r['n'], 'icon' => null, 'mono' => false], $slice);
    [$start, $end] = $this->bounds($w['period']);
    $total = $this->visits($this->og->handler('analytics:range')->split($start, $end));
    return $this->paged(['period' => $w['period'], 'list' => 'models', 'total' => $total, 'rows' => $out], $page, $limit);
  }

  public const PAGE_LISTS = ['top', 'entry', 'exit', 'notfound'];

  public const PAGE_LIMIT = 10;

  public const PAGE_LIMIT_MAX = 100;

  public function pages(string $period, string $list, int $limit = self::PAGE_LIMIT, string $q = '', int $page = 0, bool $cols = false,
                        string $sort = '', string $dir = 'desc'): array {
    $cols   = $this->needCols($cols, 'pages');
    $period = $this->period($period);
    $list   = in_array($list, self::PAGE_LISTS, true) ? $list : self::PAGE_LISTS[0];
    [$start, $end] = $this->bounds($period);
    $range  = $this->og->handler('analytics:range')->split($start, $end);
    $this->prepGrowth($period, $start, $end);
    $limit  = max(1, min(self::PAGE_LIMIT_MAX, $limit));
    $q      = trim($q);
    $like   = mb_strlen($q) >= 2 ? '%' . addcslashes($q, '%_\\') . '%' : null;
    $res    = $this->t('resources');
    $views  = $this->t('views');
    $sess   = $this->t('sessions');
    $join   = fn (string $col) => $like !== null ? " JOIN {$res} r ON r.id = {$col} AND r.url LIKE ?" : '';
    $lb     = $like !== null ? [$like] : [];

    $column = ['top' => 'visits', 'entry' => 'entries', 'exit' => 'exits', 'notfound' => 'not_found'][$list];
    $summary = fn (string $in, array $binds) => $this->og->db->raw(
      "SELECT dp.resource_id AS k, SUM(dp.{$column}) AS n FROM {$this->t('daily_pages')} dp{$join('dp.resource_id')}
       WHERE dp.date IN ({$in}){$this->clean('dp')} GROUP BY dp.resource_id HAVING n > 0", array_merge($lb, $binds)
    );
    $detail = fn (string $from, string $to) => $this->og->db->raw([
      'top'   => "SELECT v.resource_id AS k, COUNT(DISTINCT v.session_id) AS n FROM {$views} v{$join('v.resource_id')}
                  WHERE v.viewed_at >= ? AND v.viewed_at < ?{$this->clean('v')}{$this->seg('views', 'v')} GROUP BY v.resource_id",
      'entry' => "SELECT s.landing_resource_id AS k, COUNT(*) AS n FROM {$sess} s{$join('s.landing_resource_id')}
                  WHERE s.started_at >= ? AND s.started_at < ? AND s.landing_resource_id IS NOT NULL{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY s.landing_resource_id",
      'exit'  => "SELECT v.resource_id AS k, COUNT(*) AS n
                  FROM (SELECT MAX(v.id) AS id FROM {$views} v JOIN {$sess} s ON s.id = v.session_id
                        WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY v.session_id) last
                  JOIN {$views} v ON v.id = last.id{$join('v.resource_id')}
                  GROUP BY v.resource_id",
      'notfound' => "SELECT v.resource_id AS k, COUNT(*) AS n FROM {$views} v{$join('v.resource_id')}
                  WHERE v.viewed_at >= ? AND v.viewed_at < ? AND v.page_status IN (404, 410){$this->clean('v')}{$this->seg('views', 'v')} GROUP BY v.resource_id",
    ][$list], $list === 'exit' ? array_merge([$from, $to], $lb) : array_merge($lb, [$from, $to]));

    $pend = fn (string $from, string $to) => $this->og->handler('analytics:pending')->pages($list, $from, $to, $like !== null ? $q : null);
    $sum = $cols ? self::PAGE_COLS : [];
    if ($cols) {
      $summary = fn (string $in, array $binds) => $this->og->db->raw(
        "SELECT dp.resource_id AS k, SUM(dp.{$column}) AS n, SUM(dp.views) AS views, SUM(dp.visits) AS visits, SUM(dp.entries) AS entries,
                SUM(dp.exits) AS exits, SUM(dp.bounces) AS bounces, SUM(dp.duration) AS duration, SUM(dp.not_found) AS not_found,
                SUM(dp.entry_views) AS entry_views, SUM(dp.entry_duration) AS entry_duration
         FROM {$this->t('daily_pages')} dp{$join('dp.resource_id')}
         WHERE dp.date IN ({$in}){$this->clean('dp')} GROUP BY dp.resource_id HAVING n > 0", array_merge($lb, $binds)
      );
      $detail = fn (string $from, string $to) => $this->pageMetrics($list, $from, $to, $join, $lb);
      $pend   = null;
    }
    $this->uniq = $list === 'exit' ? null : fn (string $from, string $to) => $this->og->db->raw([
      'top'      => "SELECT v.resource_id AS k, COUNT(DISTINCT s.visitor_id) AS u FROM {$views} v JOIN {$sess} s ON s.id = v.session_id{$join('v.resource_id')}
                     WHERE v.viewed_at >= ? AND v.viewed_at < ?{$this->clean('v')}{$this->seg('views', 'v')} GROUP BY v.resource_id",
      'entry'    => "SELECT s.landing_resource_id AS k, COUNT(DISTINCT s.visitor_id) AS u FROM {$sess} s{$join('s.landing_resource_id')}
                     WHERE s.started_at >= ? AND s.started_at < ? AND s.landing_resource_id IS NOT NULL{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY s.landing_resource_id",
      'notfound' => "SELECT v.resource_id AS k, COUNT(DISTINCT s.visitor_id) AS u FROM {$views} v JOIN {$sess} s ON s.id = v.session_id{$join('v.resource_id')}
                     WHERE v.viewed_at >= ? AND v.viewed_at < ? AND v.page_status IN (404, 410){$this->clean('v')}{$this->seg('views', 'v')} GROUP BY v.resource_id",
    ][$list], array_merge($lb, [$from, $to]));
    $sortBy = $cols && isset(self::PAGE_SORT[$sort]) ? self::PAGE_SORT[$sort] : null;
    $top  = $this->merged($range, $summary, $detail, $limit, $pend, $page, $sum, $sortBy, $dir);
    $info = [];
    if ($top && array_filter($top, fn ($r) => ctype_digit((string) $r['k']))) {
      $ids = array_values(array_filter(array_map(fn ($r) => ctype_digit((string) $r['k']) ? (int) $r['k'] : 0, $top)));
      foreach ($this->og->db->raw(
        "SELECT id, url, title, post_id FROM {$res} WHERE id IN (" . implode(', ', array_fill(0, count($ids), '?')) . ')', $ids
      ) as $r) {
        $info[(int) $r['id']] = $r;
      }
    }
    $wp = $cols ? $this->postInfo(array_column($info, 'post_id')) : [];
    $from = $cols && $list === 'entry' ? $this->entrySources(array_keys($info), $range) : [];
    $rows = [];
    foreach ($top as $row) {
      $r = ctype_digit((string) $row['k']) && isset($info[(int) $row['k']])
        ? $info[(int) $row['k']] : ['url' => (string) ($row['url'] ?? ''), 'title' => (string) ($row['title'] ?? '')];
      $path   = preg_replace('#^[a-z][a-z0-9+.-]*://[^/?\#]*#i', '', (string) $r['url']);
      $rows[] = ['path' => $path !== '' ? $path : '/', 'title' => (string) ($r['title'] ?? ''), 'n' => (int) $row['n']]
        + array_intersect_key($row, array_flip($sum)) + $this->visitorsOf($row)
        + ($cols ? ($wp[(int) ($r['post_id'] ?? 0)] ?? self::NO_POST) + ['url' => (string) $r['url']] : [])
        + ($from ? ['from' => $from[(int) $row['k']] ?? []] : []);
    }

    $total = $list === 'notfound' ? $this->notFound($range) : $this->visits($range);
    return $this->paged(['period' => $period, 'list' => $list, 'total' => $total, 'rows' => $rows], $page, $limit);
  }

  public const PAGE_SORT = [
    'n'           => [self::class, 'sortN'],
    'visits'      => [self::class, 'sortVisits'],
    'views'       => [self::class, 'sortViews'],
    'entries'     => [self::class, 'sortEntries'],
    'exits'       => [self::class, 'sortExits'],
    'avg_time'    => [self::class, 'sortAvgTime'],
    'page_bounce' => [self::class, 'sortBounce'],
    'exit_rate'   => [self::class, 'sortExitRate'],
    'visitors'    => [self::class, 'sortVisitors'],
    'g_visits'    => [self::class, 'sortGrowthVisits'],
    'g_views'     => [self::class, 'sortGrowthViews'],
  ];
  public static function sortN(array $r): int { return (int) $r['n']; }
  public static function sortVisits(array $r): int { return (int) $r['visits']; }
  public static function sortViews(array $r): int { return (int) $r['views']; }
  public static function sortEntries(array $r): int { return (int) $r['entries']; }
  public static function sortExits(array $r): int { return (int) $r['exits']; }
  public static function sortAvgTime(array $r): ?float { return $r['views'] ? $r['duration'] / $r['views'] : null; }
  public static function sortBounce(array $r): ?float { return $r['entries'] ? $r['bounces'] / $r['entries'] : null; }
  public static function sortExitRate(array $r): ?float { return $r['views'] ? $r['exits'] / $r['views'] : null; }

  public const PAGE_COLS = ['views', 'visits', 'entries', 'exits', 'bounces', 'duration', 'not_found', 'entry_views', 'entry_duration'];

  public const SESSION_COLS = ['views', 'bounces', 'duration'];

  public const SESSION_SORT = [
    'n'         => [self::class, 'sortN'],
    'views'     => [self::class, 'sortViews'],
    'ppv'       => [self::class, 'sortPpv'],
    'avg_visit' => [self::class, 'sortAvgVisit'],
    'bounce'    => [self::class, 'sortVisitBounce'],
    'visitors'  => [self::class, 'sortVisitors'],
    'g_visits'  => [self::class, 'sortGrowthVisits'],
    'g_views'   => [self::class, 'sortGrowthViews'],
  ];
  public static function sortVisitors(array $r): int { return (int) ($r['visitors'] ?? 0); }
  public static function sortPpv(array $r): ?float { return $r['n'] ? $r['views'] / $r['n'] : null; }
  public static function sortAvgVisit(array $r): ?float { return $r['n'] ? $r['duration'] / $r['n'] : null; }
  public static function sortVisitBounce(array $r): ?float { return $r['n'] ? $r['bounces'] / $r['n'] : null; }

  private function sessionSort(bool $cols, string $sort): ?callable {
    return $cols && isset(self::SESSION_SORT[$sort]) ? self::SESSION_SORT[$sort] : null;
  }

  private function pageMetrics(string $list, string $from, string $to, callable $join, array $lb): array {
    $views = $this->t('views');
    $sess  = $this->t('sessions');
    $out   = [];
    $put   = function (array $rows) use (&$out) {
      foreach ($rows as $r) {
        $k = (string) $r['k'];
        $out[$k] = array_replace($out[$k] ?? ['k' => $k, 'views' => 0, 'visits' => 0, 'entries' => 0, 'exits' => 0, 'bounces' => 0, 'duration' => 0, 'not_found' => 0,
          'entry_views' => 0, 'entry_duration' => 0],
          array_map('intval', array_diff_key($r, ['k' => 1])));
      }
    };
    $put($this->og->db->raw(
      "SELECT v.resource_id AS k, COUNT(*) AS views, COUNT(DISTINCT v.session_id) AS visits, COALESCE(SUM(v.view_duration), 0) AS duration,
              SUM(v.page_status IN (404, 410)) AS not_found
       FROM {$views} v{$join('v.resource_id')}
       WHERE v.viewed_at >= ? AND v.viewed_at < ?{$this->clean('v')}{$this->seg('views', 'v')} GROUP BY v.resource_id", array_merge($lb, [$from, $to])
    ));
    $put($this->og->db->raw(
      "SELECT s.landing_resource_id AS k, COUNT(*) AS entries, COALESCE(SUM(s.is_bounce), 0) AS bounces,
              COALESCE(SUM(s.pageviews), 0) AS entry_views, COALESCE(SUM(s.duration), 0) AS entry_duration
       FROM {$sess} s{$join('s.landing_resource_id')}
       WHERE s.started_at >= ? AND s.started_at < ? AND s.landing_resource_id IS NOT NULL{$this->clean('s')}{$this->seg('sessions', 's')}
       GROUP BY s.landing_resource_id", array_merge($lb, [$from, $to])
    ));
    $put($this->og->db->raw(
      "SELECT v.resource_id AS k, COUNT(*) AS exits
       FROM (SELECT MAX(v.id) AS id FROM {$views} v JOIN {$sess} s ON s.id = v.session_id
             WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY v.session_id) last
       JOIN {$views} v ON v.id = last.id{$join('v.resource_id')}
       GROUP BY v.resource_id", array_merge([$from, $to], $lb)
    ));
    $key = ['top' => 'visits', 'entry' => 'entries', 'exit' => 'exits', 'notfound' => 'not_found'][$list];
    foreach ($out as &$r) {
      $r['n'] = $r[$key];
    }
    unset($r);
    return array_values(array_filter($out, fn (array $r) => $r['n'] > 0));
  }

  private const NO_POST = ['type' => '', 'author' => '', 'category' => '', 'published' => '', 'comments' => null];

  private function postInfo(array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids || !function_exists('get_post_type_object')) {
      return [];
    }
    global $wpdb;
    $out = [];
    foreach ($this->og->db->raw(
      "SELECT ID AS id, post_type AS type, post_author AS author, post_date AS published, comment_count AS comments
       FROM {$wpdb->posts} WHERE ID IN (" . implode(', ', array_fill(0, count($ids), '?')) . ')', $ids
    ) as $r) {
      $obj  = get_post_type_object((string) $r['type']);
      $user = (int) $r['author'] ? get_userdata((int) $r['author']) : null;
      $cats = is_object_in_taxonomy((string) $r['type'], 'category') ? wp_get_post_categories((int) $r['id'], ['fields' => 'names']) : [];
      $out[(int) $r['id']] = [
        'type'      => $obj ? (string) $obj->labels->singular_name : (string) $r['type'],
        'author'    => $user ? (string) $user->display_name : '',
        'category'  => is_array($cats) ? implode(', ', $cats) : '',
        'published' => substr((string) $r['published'], 0, 10),
        'comments'  => (int) $r['comments'],
      ];
    }
    return $out;
  }

  public const ENTRY_SOURCES = 4;

  private function entrySources(array $ids, array $range): array {
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) {
      return [];
    }
    $helper = $this->og->helper('analytics:source');
    [$case, $params] = $helper->sourceSql();
    $in    = implode(', ', array_fill(0, count($ids), '?'));
    $count = [];
    $add   = function (array $rows) use (&$count): void {
      foreach ($rows as $r) {
        $count[(int) $r['id']][(string) $r['k']] = ($count[(int) $r['id']][(string) $r['k']] ?? 0) + (int) $r['n'];
      }
    };
    if ($range['days']) {
      [$din, $dbinds] = $this->og->handler('analytics:range')->inDays($range['days']);
      $add($this->og->db->raw(
        "SELECT resource_id AS id, source AS k, SUM(visits) AS n FROM {$this->t('daily_entry_sources')}
         WHERE date IN ({$din}){$this->clean()} AND resource_id IN ({$in}) GROUP BY id, k", array_merge($dbinds, $ids)
      ));
    }
    foreach ($range['detail'] as [$from, $to]) {
      $add($this->og->db->raw(
        "SELECT s.landing_resource_id AS id, {$case} AS k, COUNT(*) AS n
         FROM {$this->t('sessions')} s LEFT JOIN {$this->t('referrers')} r ON r.id = s.referrer_id
         WHERE s.started_at >= ? AND s.started_at < ? AND s.landing_resource_id IN ({$in}){$this->clean('s')}{$this->seg('sessions', 's')}
         GROUP BY id, k", array_merge($params, [$from, $to], $ids)
      ));
    }
    $out = [];
    foreach ($count as $id => $srcs) {
      arsort($srcs);
      $out[$id] = ['rows' => [], 'others' => 0];
      foreach ($srcs as $key => $n) {
        $key = (string) $key;
        if (count($out[$id]['rows']) < self::ENTRY_SOURCES) {
          $icon = $helper->icon($key);
          $out[$id]['rows'][] = ['key' => $key, 'n' => (int) $n, 'icon' => $icon, 'mono' => in_array($icon, $helper::MONO, true),
            'app' => $helper->isApp($key), 'favicon' => $this->favicon($key, $icon)];
        } else {
          $out[$id]['others'] += (int) $n;
        }
      }
    }
    return $out;
  }

  public const SOURCE_LISTS = ['channels', 'sources'];

  public function sources(string $period, string $list, int $limit = self::PAGE_LIMIT, string $q = '', int $page = 0, bool $cols = false,
                          string $sort = '', string $dir = 'desc'): array {
    $cols   = $this->needCols($cols, 'sessions');
    $period = $this->period($period);
    $list   = in_array($list, self::SOURCE_LISTS, true) ? $list : self::SOURCE_LISTS[0];
    [$start, $end] = $this->bounds($period);
    $range  = $this->og->handler('analytics:range')->split($start, $end);
    $this->prepGrowth($period, $start, $end);
    $limit  = max(1, min(self::PAGE_LIMIT_MAX, $limit));
    $helper = $this->og->helper('analytics:source');
    [$case, $caseParams] = $list === 'channels' ? $helper->channelSql() : $helper->sourceSql();
    $col    = $list === 'channels' ? 'channel' : 'source';
    $q      = trim($q);
    $like   = $list === 'sources' && mb_strlen($q) >= 2 ? '%' . addcslashes(mb_strtolower($q), '%_\\') . '%' : null;
    $having = $like !== null ? ' HAVING LOWER(k) LIKE ?' : '';
    $lb     = $like !== null ? [$like] : [];

    $summary = fn (string $in, array $binds) => $this->og->db->raw(
      "SELECT {$col} AS k, SUM(visits) AS n{$this->colsSql($cols, false)} FROM {$this->t('daily_sources')} WHERE date IN ({$in}){$this->clean()} GROUP BY k{$having}",
      array_merge($binds, $lb)
    );
    $detail = fn (string $from, string $to) => $this->og->db->raw(
      "SELECT {$case} AS k, COUNT(*) AS n{$this->colsSql($cols, true)}
       FROM {$this->t('sessions')} s LEFT JOIN {$this->t('referrers')} r ON r.id = s.referrer_id
       WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY k{$having}",
      array_merge($caseParams, [$from, $to], $lb)
    );

    $this->uniq = fn (string $from, string $to) => $this->og->db->raw(
      "SELECT {$case} AS k, COUNT(DISTINCT s.visitor_id) AS u
       FROM {$this->t('sessions')} s LEFT JOIN {$this->t('referrers')} r ON r.id = s.referrer_id
       WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY k{$having}",
      array_merge($caseParams, [$from, $to], $lb)
    );
    $pend = fn (string $from, string $to) => array_values(array_filter(
      $this->og->handler('analytics:pending')->sources($list, $from, $to),
      fn ($r) => $like === null || stripos((string) $r['k'], $q) !== false
    ));
    $out  = [];
    $rows = $this->merged($range, $summary, $detail, $limit, $cols ? null : $pend, $page, $cols ? self::SESSION_COLS : [],
                          $this->sessionSort($cols, $sort), $dir);
    $chan = $cols && $list === 'sources' ? $this->sourceChannels(array_map(fn ($r) => (string) $r['k'], $rows), $range) : [];
    foreach ($rows as $row) {
      $key   = (string) $row['k'];
      $icon  = $list === 'sources' ? $helper->icon($key) : null;
      $out[] = ['key' => $key, 'n' => (int) $row['n'], 'icon' => $icon, 'mono' => in_array($icon, $helper::MONO, true),
        'app' => $list === 'sources' && $helper->isApp($key), 'favicon' => $list === 'sources' ? $this->favicon($key, $icon) : null]
        + $this->colsOf($row, $cols) + $this->visitorsOf($row)
        + ($chan ? ['channel' => $chan[$key] ?? ''] : []);
    }
    return $this->paged(['period' => $period, 'list' => $list, 'total' => $this->visits($range), 'rows' => $out], $page, $limit);
  }

  private function sourceChannels(array $keys, array $range): array {
    if (!$keys) {
      return [];
    }
    $helper = $this->og->helper('analytics:source');
    [$src, $sp] = $helper->sourceSql();
    [$chn, $cp] = $helper->channelSql();
    $in    = implode(', ', array_fill(0, count($keys), '?'));
    $count = [];
    $add   = function (array $rows) use (&$count): void {
      foreach ($rows as $r) {
        $count[(string) $r['k']][(string) $r['c']] = ($count[(string) $r['k']][(string) $r['c']] ?? 0) + (int) $r['n'];
      }
    };
    if ($range['days']) {
      [$din, $dbinds] = $this->og->handler('analytics:range')->inDays($range['days']);
      $add($this->og->db->raw(
        "SELECT source AS k, channel AS c, SUM(visits) AS n FROM {$this->t('daily_sources')}
         WHERE date IN ({$din}){$this->clean()} AND source IN ({$in}) GROUP BY k, c", array_merge($dbinds, $keys)
      ));
    }
    foreach ($range['detail'] as [$from, $to]) {
      $add($this->og->db->raw(
        "SELECT {$src} AS k, {$chn} AS c, COUNT(*) AS n
         FROM {$this->t('sessions')} s LEFT JOIN {$this->t('referrers')} r ON r.id = s.referrer_id
         WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY k, c HAVING k IN ({$in})",
        array_merge($sp, $cp, [$from, $to], $keys)
      ));
    }
    $out = [];
    foreach ($count as $k => $cs) {
      arsort($cs);
      $out[(string) $k] = (string) array_key_first($cs);
    }
    return $out;
  }

  public const GEO_LISTS = ['countries' => null, 'regions' => 'region', 'cities' => 'city'];

  public const GEO_LIMIT_MAX = 300;

  public function points(string $period): array {
    $period = $this->period($period);
    [$start, $end] = $this->bounds($period);
    $range  = $this->og->handler('analytics:range')->split($start, $end);
    $out    = ['period' => $period, 'points' => $this->pointsWhere('s.started_at >= ? AND s.started_at < ?', [$range['from'], $range['to']])];
    if (!function_exists('apply_filters')) {
      return $out;
    }
    $more = apply_filters('onlygrow_analytics_geo_points', $out, $period, $this, $this->og);
    return is_array($more) ? $more + $out : $out;
  }

  public function pointsWhere(string $where, array $binds): array {
    $geo    = $this->t('geolocations');
    $sql    = fn (string $where) => "
      SELECT ROUND(g.latitude, 1) AS lat, ROUND(g.longitude, 1) AS lon, MAX(g.city) AS city,
             MAX(UPPER(COALESCE(g.country_code, ''))) AS cc, COUNT(*) AS n
      FROM {$this->t('sessions')} s JOIN {$geo} g ON g.id = s.geo_id AND g.latitude IS NOT NULL AND g.longitude IS NOT NULL
      WHERE {$where}{$this->clean('s')}{$this->seg('sessions', 's')}
      GROUP BY lat, lon ORDER BY n DESC LIMIT " . self::POINTS_MAX;
    $cast   = fn (array $rows) => array_map(fn ($r) => [
      'lat' => (float) $r['lat'], 'lon' => (float) $r['lon'], 'city' => (string) ($r['city'] ?? ''), 'cc' => (string) $r['cc'], 'n' => (int) $r['n'],
    ], $rows);
    return $cast($this->og->db->raw($sql($where), $binds));
  }

  public const POINTS_MAX = 2000;

  public function geo(string $period, string $list, int $limit = self::PAGE_LIMIT, string $q = '', int $page = 0, bool $cols = false,
                      string $sort = '', string $dir = 'desc'): array {
    $cols   = $this->needCols($cols, 'sessions');
    $period = $this->period($period);
    $list   = array_key_exists($list, self::GEO_LISTS) ? $list : array_key_first(self::GEO_LISTS);
    $col    = self::GEO_LISTS[$list];
    [$start, $end] = $this->bounds($period);
    $range  = $this->og->handler('analytics:range')->split($start, $end);
    $this->prepGrowth($period, $start, $end);
    $limit  = max(1, min(self::GEO_LIMIT_MAX, $limit));
    $q      = trim($q);
    $like   = $col !== null && mb_strlen($q) >= 2 ? '%' . addcslashes(mb_strtolower($q), '%_\\') . '%' : null;
    $lb     = $like !== null ? [$like] : [];

    $nameSql = $col !== null ? $col : "''";
    $where   = $col !== null ? " AND {$col} <> ''" . ($like !== null ? " AND LOWER({$col}) LIKE ?" : '') : '';
    $summary = fn (string $in, array $binds) => $this->og->db->raw(
      "SELECT country_code AS cc, {$nameSql} AS name, SUM(visits) AS n{$this->colsSql($cols, false)} FROM {$this->t('daily_geo')}
       WHERE date IN ({$in}){$where}{$this->clean()} GROUP BY cc, name",
      array_merge($binds, $lb)
    );
    $detail = function (string $from, string $to) use ($col, $like, $lb, $cols) {
      $geo = $this->t('geolocations');
      $sql = $col === null
        ? "SELECT UPPER(COALESCE(g.country_code, '')) AS cc, '' AS name, COUNT(*) AS n{$this->colsSql($cols, true)}
           FROM {$this->t('sessions')} s LEFT JOIN {$geo} g ON g.id = s.geo_id
           WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY cc"
        : "SELECT UPPER(COALESCE(g.country_code, '')) AS cc, g.{$col} AS name, COUNT(*) AS n{$this->colsSql($cols, true)}
           FROM {$this->t('sessions')} s JOIN {$geo} g ON g.id = s.geo_id AND g.{$col} IS NOT NULL AND g.{$col} <> ''"
          . ($like !== null ? " AND LOWER(g.{$col}) LIKE ?" : '') . "
           WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY cc, name";
      return $this->og->db->raw($sql, $col === null ? [$from, $to] : array_merge($lb, [$from, $to]));
    };
    $key = fn (array $rows) => array_map(
      fn ($r) => ['k' => $col === null ? strtoupper((string) $r['cc']) : strtoupper((string) $r['cc']) . '|' . $r['name']] + $r, $rows
    );

    $this->uniq = function (string $from, string $to) use ($col, $like, $lb) {
      $geo = $this->t('geolocations');
      $sql = $col === null
        ? "SELECT UPPER(COALESCE(g.country_code, '')) AS k, COUNT(DISTINCT s.visitor_id) AS u
           FROM {$this->t('sessions')} s LEFT JOIN {$geo} g ON g.id = s.geo_id
           WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY k"
        : "SELECT CONCAT(UPPER(COALESCE(g.country_code, '')), '|', g.{$col}) AS k, COUNT(DISTINCT s.visitor_id) AS u
           FROM {$this->t('sessions')} s JOIN {$geo} g ON g.id = s.geo_id AND g.{$col} IS NOT NULL AND g.{$col} <> ''"
          . ($like !== null ? " AND LOWER(g.{$col}) LIKE ?" : '') . "
           WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY k";
      return $this->og->db->raw($sql, $col === null ? [$from, $to] : array_merge($lb, [$from, $to]));
    };
    $flags = $this->og->dir('public/app/extensions/analytics/assets/img/flags');
    $has   = [];
    $out   = [];
    $pend = fn (string $f, string $t) => $key(array_values(array_filter(
      $this->og->handler('analytics:pending')->geo($col, $f, $t),
      fn ($r) => $like === null || stripos((string) $r['name'], $q) !== false
    )));
    foreach ($this->merged($range, fn ($in, $b) => $key($summary($in, $b)), fn ($f, $t) => $key($detail($f, $t)), $limit, $cols ? null : $pend, $page,
                             $cols ? self::SESSION_COLS : [], $this->sessionSort($cols, $sort), $dir) as $row) {
      $cc    = strtoupper((string) $row['cc']);
      $name  = (string) ($row['name'] ?? '');
      $flag  = $has[$cc] ??= preg_match('/^[A-Z]{2}$/', $cc) === 1 && is_file($flags . '/' . strtolower($cc) . '.svg');
      $out[] = ['key' => (string) $row['k'], 'n' => (int) $row['n'], 'cc' => $cc, 'name' => $name, 'flag' => $flag] + $this->colsOf($row, $cols)
        + $this->visitorsOf($row);
    }
    return $this->paged(['period' => $period, 'list' => $list, 'total' => $this->visits($range), 'rows' => $out], $page, $limit);
  }

  public const DEVICE_LISTS = ['browsers' => 'browser', 'os' => 'os', 'devices' => 'device_type'];

  public function devices(string $period, string $list, int $limit = self::PAGE_LIMIT, string $q = '', int $page = 0, bool $cols = false,
                          string $sort = '', string $dir = 'desc'): array {
    if ($list === 'models') {
      return $this->deviceModels($period, $limit, $q, $page);
    }
    $cols   = $this->needCols($cols, 'sessions');
    $period = $this->period($period);
    $list   = isset(self::DEVICE_LISTS[$list]) ? $list : array_key_first(self::DEVICE_LISTS);
    $col    = self::DEVICE_LISTS[$list];
    [$start, $end] = $this->bounds($period);
    $range  = $this->og->handler('analytics:range')->split($start, $end);
    $this->prepGrowth($period, $start, $end);
    $limit  = max(1, min(self::PAGE_LIMIT_MAX, $limit));
    $q      = trim($q);
    $like   = mb_strlen($q) >= 2 ? '%' . addcslashes(mb_strtolower($q), '%_\\') . '%' : null;
    $having = $like !== null ? ' HAVING LOWER(k) LIKE ?' : '';
    $lb     = $like !== null ? [$like] : [];

    $summary = fn (string $in, array $binds) => $this->og->db->raw(
      "SELECT {$col} AS k, SUM(visits) AS n{$this->colsSql($cols, false)} FROM {$this->t('daily_devices')} WHERE date IN ({$in}){$this->clean()} GROUP BY k{$having}",
      array_merge($binds, $lb)
    );
    $detail = fn (string $from, string $to) => $this->og->db->raw(
      "SELECT COALESCE(NULLIF(d.{$col}, ''), 'Unknown') AS k, COUNT(*) AS n{$this->colsSql($cols, true)}
       FROM {$this->t('sessions')} s LEFT JOIN {$this->t('devices')} d ON d.id = s.device_id
       WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY k{$having}",
      array_merge([$from, $to], $lb)
    );

    $this->uniq = fn (string $from, string $to) => $this->og->db->raw(
      "SELECT COALESCE(NULLIF(d.{$col}, ''), 'Unknown') AS k, COUNT(DISTINCT s.visitor_id) AS u
       FROM {$this->t('sessions')} s LEFT JOIN {$this->t('devices')} d ON d.id = s.device_id
       WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}{$this->seg('sessions', 's')} GROUP BY k{$having}",
      array_merge([$from, $to], $lb)
    );
    $helper = $this->og->helper('analytics:device');
    $icons  = isset($helper::ICON_DIRS[$list])
      ? $this->og->dir('public/app/extensions/analytics/assets/img/' . $helper::ICON_DIRS[$list]) : null;
    $pend = fn (string $from, string $to) => array_values(array_filter(
      $this->og->handler('analytics:pending')->devices($col, $from, $to),
      fn ($r) => $like === null || stripos((string) $r['k'], $q) !== false
    ));
    $out = [];
    foreach ($this->merged($range, $summary, $detail, $limit, $cols ? null : $pend, $page, $cols ? self::SESSION_COLS : [],
                           $this->sessionSort($cols, $sort), $dir) as $row) {
      $key = (string) $row['k'];
      [$icon, $mono] = $icons !== null && $key !== 'Unknown' ? $helper->icon($icons, $key) : [null, false];
      $out[] = ['key' => $key, 'n' => (int) $row['n'], 'icon' => $icon, 'mono' => $mono] + $this->colsOf($row, $cols) + $this->visitorsOf($row);
    }
    return $this->paged(['period' => $period, 'list' => $list, 'total' => $this->visits($range), 'rows' => $out], $page, $limit);
  }

  public function online(): array {
    $seconds = max(1, (int) $this->og->helper('analytics:settings')->get('online_seconds', 30));
    $cutoff  = time() - $seconds;
    $tokens  = [];

    $rows = $this->og->db->raw(
      "SELECT session_token FROM {$this->t('sessions')} WHERE last_seen_at >= ?{$this->clean()}", [$this->og->date->toMysql('@' . ($cutoff))]
    );
    foreach ($rows as $row) {
      $tokens[$row['session_token']] = true;
    }

    $file  = $this->og->file;
    $track = $this->og->load('handler', 'analytics:track');
    $dir   = $this->og->storage($track::QUEUE);
    $files = array_merge($file->files($dir, 'tracking-*.jsonl'), $file->files($dir, 'tracking-*.processing'));
    $exclude = $this->og->helper('analytics:flag')->excluded();
    $latest  = [];
    foreach ($files as $path) {
      if (($file->modified($path) ?? 0) < $cutoff) {
        continue;
      }
      $lines = explode("\n", (string) $file->read($path, ''));
      for ($i = count($lines) - 1; $i >= 0; $i--) {
        $d = $lines[$i] !== '' ? json_decode($lines[$i], true) : null;
        if (!is_array($d)) {
          continue;
        }
        $ts = (int) ($d['timestamp'] ?? 0);
        if ($ts < $cutoff) {
          break;
        }
        $tok = (string) ($d['session_token'] ?? '');
        if ($tok === '' || ($exclude && (int) ($d['flag'] ?? 0) > 0)) {
          continue;
        }
        if (!isset($latest[$tok]) || $ts > $latest[$tok][0]) {
          $latest[$tok] = [$ts, ($d['action'] ?? '') === 'leave'];
        }
      }
    }
    $gone = time() - max(0, (int) $this->og->helper('analytics:settings')->get('online_leave_seconds'));
    foreach ($latest as $tok => [$ts, $leave]) {
      if ($leave && $ts < $gone) {
        unset($tokens[$tok]);
      } else {
        $tokens[$tok] = true;
      }
    }

    return ['online' => count($tokens), 'seconds' => $seconds];
  }

  private function clean(string $alias = ''): string {
    return $this->og->helper('analytics:flag')->clean($alias);
  }

  private function favicon(string $key, ?string $icon): ?string {
    if ($icon !== null || $key === '' || !str_contains($key, '.') || str_starts_with($key, 'app:')) {
      return null;
    }
    return $this->og->handler('analytics:favicon')->url($key);
  }

  private function seg(string $table, string $alias = ''): string {
    return $this->og->handler('analytics:segment')->on($table, $alias);
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

