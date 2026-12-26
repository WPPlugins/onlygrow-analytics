<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class RangeHandler implements OgAware {
  use OgAwareTrait;

  public function split(\DateTimeImmutable $start, \DateTimeImmutable $end): array {
    $utc  = new \DateTimeZone('UTC');
    $from = $start->setTimezone($utc)->format('Y-m-d H:i:s');
    $to   = $end->setTimezone($utc)->format('Y-m-d H:i:s');
    $out  = ['from' => $from, 'to' => $to, 'days' => [], 'detail' => []];
    if ($from >= $to) {
      return $out;
    }
    $time = $this->og->helper('analytics:time');
    if ($this->og->handler('analytics:segment')->active() || $time->viewZone()->getName() !== $time->dayZoneName()) {
      $out['detail'] = [[$from, $to]];
      return $out;
    }

    $zone  = $time->dayZone();
    $first = $start->setTimezone($zone)->format('Y-m-d');
    $last  = $end->modify('-1 second')->setTimezone($zone)->format('Y-m-d');
    $made  = array_flip(array_column($this->og->db->raw(
      "SELECT date FROM {$this->og->db->prefixFor('app')}daily_totals WHERE date >= ? AND date <= ?", [$first, $last]
    ), 'date'));

    for ($d = new \DateTimeImmutable($first, $zone); $d->format('Y-m-d') <= $last; $d = $d->modify('+1 day')) {
      $day = $d->format('Y-m-d');
      [$ds, $de] = $time->dayBounds($day);
      if ($ds >= $from && $de <= $to && isset($made[$day])) {
        $out['days'][] = $day;
        continue;
      }
      $seg = [max($ds, $from), min($de, $to)];
      $n   = count($out['detail']);
      if ($n > 0 && $out['detail'][$n - 1][1] === $seg[0]) {
        $out['detail'][$n - 1][1] = $seg[1];
      } else {
        $out['detail'][] = $seg;
      }
    }
    return $out;
  }

  public function inDays(array $days): array {
    return $days ? [implode(', ', array_fill(0, count($days), '?')), array_values($days)] : ['NULL', []];
  }
}

