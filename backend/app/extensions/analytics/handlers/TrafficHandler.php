<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class TrafficHandler implements OgAware {
  use OgAwareTrait;

  public const HIGH = 5000;
  private const STATE = 'analytics/traffic.json';
  private const DAYS  = 7;
  public const QUIET = 'quiet';
  private const QUIET_MIN_VIEWS = 100;
  private const DEFAULT_QUIET = 3;

  public function run(bool $force = false): array {
    $p     = $this->og->db->prefixFor('app');
    $today = $this->og->helper('analytics:time')->today();
    $days  = $this->og->db->raw(
      "SELECT date, SUM(views) AS views FROM {$p}daily_totals WHERE date < ?{$this->og->helper('analytics:flag')->clean()} GROUP BY date ORDER BY date DESC LIMIT " . self::DAYS, [$today]
    );
    $views = array_map(fn ($r) => (int) $r['views'], $days);
    $max   = $days ? $days[array_search(max($views), $views, true)] : null;

    $peak = $this->og->db->raw("
      SELECT LEFT(viewed_at, 13) AS h, COUNT(*) AS n FROM {$p}views
      WHERE viewed_at >= ?{$this->og->helper('analytics:flag')->clean()} GROUP BY h ORDER BY n DESC LIMIT 1
    ", [$this->og->date->toMysql('@' . (time() - self::DAYS * 86400))])[0] ?? null;

    $settings = $this->og->helper('analytics:settings');
    $mode     = $peak && (int) $peak['n'] >= self::HIGH ? 'high_traffic' : 'balanced';
    if ($mode !== (string) $settings->get('traffic_mode')) {
      $settings->set(['traffic_mode' => $mode]);
      $this->og->log->info('modo de tráfico cambiado', ['to' => $mode, 'peak_hour' => (int) ($peak['n'] ?? 0)], ['module' => 'analytics-traffic']);
    }

    $quiet = $this->measureQuiet();
    $out = [
      'quiet_hour'   => $quiet['hour'],
      'avg_day'      => $views ? (int) round(array_sum($views) / count($views)) : 0,
      'max_day'      => $max ? (int) $max['views'] : 0,
      'max_day_date' => $max['date'] ?? null,
      'peak_hour'    => (int) ($peak['n'] ?? 0),
      'peak_hour_at' => $peak ? $peak['h'] . ':00 UTC' : null,
      'mode'         => $mode,
      'at'           => $this->og->date->toMysql(),
    ];
    $this->og->file->disk('storage')->putJson(self::STATE, $out);
    return $out;
  }

  public function quietHour(): int {
    $q = $this->og->helper('analytics:state')->get(self::QUIET);
    if (is_array($q) && isset($q['hour']) && (int) ($q['next'] ?? 0) > time()) {
      return (int) $q['hour'];
    }
    return $this->measureQuiet()['hour'];
  }

  public function quietDue(string $job): bool {
    $hour = $this->quietHour();
    $now  = time();
    $mark = gmmktime($hour, 0, 0, (int) gmdate('n', $now), (int) gmdate('j', $now), (int) gmdate('Y', $now));
    if ($mark > $now) {
      $mark -= 86400;
    }
    $q = (array) $this->og->helper('analytics:state')->get(self::QUIET, []);
    return (int) ($q['done'][$job] ?? 0) < $mark;
  }

  public function quietDone(string $job): void {
    $state = $this->og->helper('analytics:state');
    $q = (array) $state->get(self::QUIET, []);
    $q['done'][$job] = time();
    $state->set(self::QUIET, $q);
  }

  private function measureQuiet(): array {
    $p    = $this->og->db->prefixFor('app');
    $rows = $this->og->db->raw("SELECT HOUR(viewed_at) AS h, COUNT(*) AS n FROM {$p}views
      WHERE viewed_at >= ?{$this->og->helper('analytics:flag')->clean()} GROUP BY h", [$this->og->date->toMysql('@' . (time() - self::DAYS * 86400))]);
    $by = array_fill(0, 24, 0);
    foreach ($rows as $r) {
      $by[(int) $r['h']] = (int) $r['n'];
    }
    $zone  = $this->og->helper('analytics:time')->dayZone();
    $night = (int) (new \DateTimeImmutable('today ' . self::DEFAULT_QUIET . ':00', $zone))->setTimezone(new \DateTimeZone('UTC'))->format('G');
    $hour  = $night;
    if (array_sum($by) >= self::QUIET_MIN_VIEWS) {
      $best = PHP_INT_MAX;
      foreach ($by as $h => $n) {
        $far = min(abs($h - $night), 24 - abs($h - $night));
        if ($n < $best || ($n === $best && $far < min(abs($hour - $night), 24 - abs($hour - $night)))) {
          [$best, $hour] = [$n, $h];
        }
      }
    }
    $state = $this->og->helper('analytics:state');
    $old   = (array) $state->get(self::QUIET, []);
    $q     = ['hour' => $hour, 'views' => $by[$hour], 'at' => $this->og->date->toMysql(), 'next' => time() + self::DAYS * 86400]
      + (isset($old['done']) ? ['done' => $old['done']] : []);
    $state->set(self::QUIET, $q);
    return $q;
  }

  public function last(): ?array {
    $data = $this->og->file->disk('storage')->json(self::STATE, null);
    return is_array($data) ? $data : null;
  }
}

