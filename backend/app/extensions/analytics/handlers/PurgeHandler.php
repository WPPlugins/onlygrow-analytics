<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class PurgeHandler implements OgAware {
  use OgAwareTrait;

  private const CHUNK     = 5000;
  private const MAX_LOOPS = 20;

  public function run(bool $force = false): array {
    $days   = max(1, (int) $this->og->helper('analytics:settings')->get('raw_retention_days'));
    $cutoff = gmdate('Y-m-d', time() - $days * 86400) . ' 00:00:00';

    $last = $this->og->db->raw("SELECT MAX(date) AS d FROM {$this->t('daily_totals')}")[0]['d'] ?? null;
    if (!$last) {
      return ['skipped' => 'sin resúmenes todavía'];
    }
    $lastClosed = $this->og->helper('analytics:time')->dayBounds($last)[1];
    $cutoff     = min($cutoff, $lastClosed);

    $done = [
      'views'        => $this->chunked('views', 'viewed_at', $cutoff),
      'events'       => $this->chunked('events', 'occurred_at', $cutoff),
      'view_plugins' => $this->chunked('view_plugins', 'created_at', $cutoff),
      'sessions'     => $this->chunked('sessions', 'started_at', $cutoff),
      'visitors'     => $this->chunked('visitors', 'last_seen_at', $cutoff),
    ];
    $done['device_profiles'] = (int) $this->og->db->raw("
      DELETE p FROM {$this->t('device_profiles')} p
      LEFT JOIN {$this->t('visitors')} v ON v.visitor_token = p.visitor_token
      WHERE v.id IS NULL
    ");
    $done['geolocations'] = $this->orphanGeo();
    $done['cutoff'] = $cutoff;

    if (array_sum(array_filter($done, 'is_int')) > 0) {
      $this->og->log->info('purga del detalle', $done, ['module' => 'analytics-purge']);
    }
    return $done;
  }

  private function chunked(string $table, string $column, string $cutoff): int {
    $total = 0;
    for ($i = 0; $i < self::MAX_LOOPS; $i++) {
      $n = (int) $this->og->db->raw("DELETE FROM {$this->t($table)} WHERE {$column} < ? LIMIT " . self::CHUNK, [$cutoff]);
      $total += $n;
      if ($n < self::CHUNK) {
        break;
      }
    }
    return $total;
  }

  private function orphanGeo(): int {
    $before = $this->og->date->toMysql('@' . (time() - 86400));
    $total  = 0;
    for ($i = 0; $i < self::MAX_LOOPS; $i++) {
      $n = (int) $this->og->db->raw(
        "DELETE FROM {$this->t('geolocations')} WHERE created_at < ?
         AND id NOT IN (SELECT geo_id FROM {$this->t('sessions')} WHERE geo_id IS NOT NULL) LIMIT " . self::CHUNK,
        [$before]
      );
      $total += $n;
      if ($n < self::CHUNK) {
        break;
      }
    }
    return $total;
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

