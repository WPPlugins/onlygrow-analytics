<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class OnlinePeakHandler implements OgAware {
  use OgAwareTrait;

  private const LOOKBACK_SECONDS = 6 * 3600;

  public function hourly(string $from, string $to, \DateTimeZone $zone): array {
    $window = max(1, (int) $this->og->helper('analytics:settings')->get('online_seconds', 30));
    $start  = (int) strtotime($from . ' UTC');
    $end    = min((int) strtotime($to . ' UTC'), time());
    if ($end <= $start) {
      return [];
    }
    $human = [];
    $all   = [];
    foreach ($this->og->db->raw(
      "SELECT started_at AS s, duration AS d, flag FROM {$this->og->db->prefixFor('app')}sessions
       WHERE started_at >= ? AND started_at < ?",
      [$this->og->date->toMysql('@' . ($start - self::LOOKBACK_SECONDS)), $to]
    ) as $row) {
      $in  = (int) strtotime($row['s'] . ' UTC');
      $out = $in + max(0, (int) $row['d']) + $window;
      if ($out <= $start) {
        continue;
      }
      $all[] = [$in, $out];
      if ((int) $row['flag'] === 0) {
        $human[] = [$in, $out];
      }
    }

    $out = [];
    foreach ([0 => $human, 1 => $all] as $i => $spans) {
      foreach ($this->sweep($spans, $start, $end, $zone) as $hour => $peak) {
        $out[$hour] ??= [0, 0];
        $out[$hour][$i] = $peak;
      }
    }
    ksort($out);
    return $out;
  }

  private function sweep(array $spans, int $start, int $end, \DateTimeZone $zone): array {
    if (!$spans) {
      return [];
    }
    $events = [];
    foreach ($spans as [$in, $out]) {
      $events[] = [$in, 1];
      $events[] = [$out, -1];
    }
    usort($events, fn ($a, $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);

    $peaks = [];
    $now   = 0;
    $i     = 0;
    $n     = count($events);
    $offset = $zone->getOffset(new \DateTimeImmutable('@' . $start));
    for ($h = $start - (($start + $offset) % 3600 + 3600) % 3600; $h < $end; $h += 3600) {
      $from = max($h, $start);
      $to   = min($h + 3600, $end);
      while ($i < $n && $events[$i][0] <= $from) {
        $now += $events[$i++][1];
      }
      $peak = $now;
      while ($i < $n && $events[$i][0] < $to) {
        $now += $events[$i][1];
        if ($events[$i++][1] > 0 && $now > $peak) {
          $peak = $now;
        }
      }
      if ($peak > 0) {
        $key         = (new \DateTimeImmutable('@' . $h))->setTimezone($zone)->format('Y-m-d H');
        $peaks[$key] = max($peaks[$key] ?? 0, $peak);
      }
    }
    return $peaks;
  }
}

