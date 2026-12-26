<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use DateTimeImmutable;
use DateTimeZone;
use OgAware;
use OgAwareTrait;

final class RetentionHandler implements OgAware {
  use OgAwareTrait;

  public function run(bool $force = false): array {
    $s = $this->og->helper('analytics:settings');
    return [
      'weekly'  => $this->calculate('weekly', (int) $s->get('retention_periods_back')),
      'monthly' => $this->calculate('monthly', (int) $s->get('retention_periods_back_monthly')),
    ];
  }

  private function calculate(string $type, int $back): int {
    $weekly = $type === 'weekly';
    $now    = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $since  = $now->modify($weekly ? "-{$back} weeks" : "-{$back} months");
    $window = $now->modify('-' . (int) $this->og->helper('analytics:settings')->get('raw_retention_days') . ' days');
    if ($window > $since) {
      $since = $window;
    }
    $expr   = static fn (string $col) => $weekly ? "YEARWEEK({$col}, 3)" : "DATE_FORMAT({$col}, '%Y%m')";

    $rows = $this->og->db->raw("
      SELECT v.id AS visitor, {$expr('v.first_seen_at')} AS acquired, {$expr('s.started_at')} AS active
      FROM {$this->t('visitors')} v
      JOIN {$this->t('sessions')} s ON s.visitor_id = v.id
      WHERE v.first_seen_at >= ?{$this->og->helper('analytics:flag')->clean('s')}
      GROUP BY v.id, acquired, active
    ", [$since->format('Y-m-d H:i:s')]);
    if (!$rows) {
      return 0;
    }

    $cohorts = [];
    foreach ($rows as $r) {
      $n = $this->distance((int) $r['acquired'], (int) $r['active'], $weekly);
      if ($n >= 0 && $n <= $back) {
        $cohorts[(int) $r['acquired']][$n][(int) $r['visitor']] = true;
      }
    }

    $now   = $this->og->date->toMysql();
    $today = $weekly ? (int) gmdate('oW') : (int) gmdate('Ym');
    $binds = [];
    $count = 0;
    foreach ($cohorts as $period => $byN) {
      $acquired = count(array_unique(array_merge(...array_map('array_keys', $byN))));
      $maxN     = min($back, $this->distance($period, $today, $weekly));
      for ($n = 0; $n <= $maxN; $n++) {
        $returned = $n === 0 ? $acquired : count($byN[$n] ?? []);
        array_push($binds, $type, $this->label($period, $weekly), $n, $acquired, $returned,
          $acquired ? round($returned / $acquired * 100, 2) : 0, $now);
        $count++;
      }
    }

    $this->og->db->raw("
      INSERT INTO {$this->t('retention_cohorts')}
        (cohort_type, cohort_period, period_number, visitors_acquired, visitors_returned, retention_rate, calculated_at)
      VALUES " . implode(', ', array_fill(0, $count, '(?, ?, ?, ?, ?, ?, ?)')) . "
      ON DUPLICATE KEY UPDATE
        visitors_acquired = VALUES(visitors_acquired),
        visitors_returned = VALUES(visitors_returned),
        retention_rate    = VALUES(retention_rate),
        calculated_at     = VALUES(calculated_at)
    ", $binds);
    return count($cohorts);
  }

  private function distance(int $from, int $to, bool $weekly): int {
    if (!$weekly) {
      return (intdiv($to, 100) - intdiv($from, 100)) * 12 + ($to % 100) - ($from % 100);
    }
    $a = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->setISODate(intdiv($from, 100), $from % 100);
    $b = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->setISODate(intdiv($to, 100), $to % 100);
    return (int) round(($b->getTimestamp() - $a->getTimestamp()) / (7 * 86400));
  }

  private function label(int $period, bool $weekly): string {
    return $weekly
      ? sprintf('%d-W%02d', intdiv($period, 100), $period % 100)
      : sprintf('%d-%02d', intdiv($period, 100), $period % 100);
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

