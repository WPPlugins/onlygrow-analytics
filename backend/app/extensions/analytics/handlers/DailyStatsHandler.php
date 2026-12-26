<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class DailyStatsHandler implements OgAware {
  use OgAwareTrait;

  public const PARTS = [
    'daily/pages', 'daily/sources', 'daily/campaigns', 'daily/devices', 'daily/geo', 'daily/events', 'daily/plugins', 'daily/flagged', 'daily/online',
    'daily/entry-sources', 'daily/totals',
  ];

  private const DAY_ZONE = 'analytics/daily-stats-zone.json';
  private const SUMMARY_V = 7;
  private const PER_RUN = 30;
  private const BUDGET_SECONDS = 20;

  public function run(bool $force = false): array {
    $began = microtime(true);
    $time  = $this->og->helper('analytics:time');
    $views = $this->t('views');
    $lookback = max(1, (int) $this->og->helper('analytics:settings')->get('raw_retention_days'));
    $since    = $this->og->date->toMysql('@' . (time() - $lookback * 86400));

    $this->syncZone($time->dayZoneName(), $since);

    $zone  = $time->dayZone();
    $utc   = new \DateTimeZone('UTC');
    $local = [];
    foreach ($this->og->db->raw("SELECT DISTINCT LEFT(viewed_at, 13) AS h FROM {$views} WHERE viewed_at >= ?", [$since]) as $row) {
      $h = new \DateTimeImmutable($row['h'] . ':00:00', $utc);
      $local[$h->setTimezone($zone)->format('Y-m-d')] = true;
      $local[$h->modify('+59 minutes')->setTimezone($zone)->format('Y-m-d')] = true;
    }
    $done = array_flip(array_column(
      $this->og->db->raw("SELECT date FROM {$this->t('daily_totals')} WHERE date >= ?", [substr($since, 0, 10)]),
      'date'
    ));

    $settle = (int) ceil((int) $this->og->helper('analytics:settings')->get('session_duration_ms') / 1000);
    $now    = $this->og->date->toMysql('@' . (time() - $settle));
    $queued = $force ? null : $this->oldestQueued();
    $today  = $time->today();

    $days = [];
    ksort($local);
    foreach (array_keys($local) as $day) {
      $end = $time->dayBounds($day)[1];
      if ($force && $day === $today) {
        $days[] = $day;
        continue;
      }
      if ($end > $now || ($queued !== null && $end > $queued)) {
        break;
      }
      if (!isset($done[$day])) {
        $days[] = $day;
      }
    }

    $made = [];
    foreach ($days as $day) {
      if (count($made) >= self::PER_RUN || microtime(true) - $began > self::BUDGET_SECONDS) {
        break;
      }
      $this->aggregate($day);
      $made[] = $day;
    }
    $months = microtime(true) - $began < self::BUDGET_SECONDS ? $this->og->handler('analytics:monthly-visitors')->run($since)['months'] : [];
    return ['days' => $made, 'months' => $months, 'zone' => $time->dayZoneName(), 'pending' => count($days) - count($made)];
  }

  public function aggregate(string $day): void {
    [$from, $to] = $this->og->helper('analytics:time')->dayBounds($day);
    $this->og->handler('analytics:bots')->mark($from, $to);
    foreach (self::PARTS as $part) {
      $this->og->handler('analytics:' . $part)->aggregate($day, $from, $to);
    }
  }

  public function tables(): array {
    return array_map(fn (string $part) => $this->og->load('handler', 'analytics:' . $part)::TABLE, self::PARTS);
  }

  private function syncZone(string $zone, string $since): void {
    $disk  = $this->og->file->disk('storage');
    $mark  = (array) $disk->json(self::DAY_ZONE, []);
    $prev  = (string) ($mark['zone'] ?? '');
    if ($prev === $zone && (int) ($mark['v'] ?? 1) >= self::SUMMARY_V) {
      return;
    }
    $from = $this->og->date->addDays(substr($since, 0, 10), 2);
    foreach ($this->tables() as $table) {
      $this->og->db->raw("DELETE FROM {$this->t($table)} WHERE date >= ?", [$from]);
    }
    $this->og->db->raw("DELETE FROM {$this->t('monthly_visitors')} WHERE month >= ?", [substr($from, 0, 8) . '01']);
    $disk->putJson(self::DAY_ZONE, ['zone' => $zone, 'v' => self::SUMMARY_V, 'since' => $from, 'at' => $this->og->date->toMysql()]);
    $this->og->log->info('cambió la zona o la forma de los resúmenes: se rehacen los días con detalle',
      ['from' => $prev ?: '(sin marca)', 'to' => $zone, 'v' => self::SUMMARY_V, 'since' => $from], ['module' => 'analytics-daily']);
  }

  private function oldestQueued(): ?string {
    $track = $this->og->load('handler', 'analytics:track');
    $dir   = $this->og->storage($track::QUEUE);
    $old   = null;
    foreach (['jsonl', 'processing'] as $ext) {
      foreach ($this->og->file->files($dir, "tracking-*.{$ext}") as $file) {
        if (preg_match('/^tracking-(\d{4}-\d{2}-\d{2})-(\d{2})/', basename($file), $m)) {
          $at  = "{$m[1]} {$m[2]}:00:00";
          $old = $old === null ? $at : min($old, $at);
        }
      }
    }
    return $old;
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

