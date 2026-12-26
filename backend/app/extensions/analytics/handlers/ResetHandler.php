<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class ResetHandler implements OgAware {
  use OgAwareTrait;

  public const TABLES = [
    'views', 'events', 'view_plugins', 'sessions', 'visitors', 'device_profiles',
    'resources', 'referrers', 'devices', 'geolocations', 'retention_cohorts',
    'daily_totals', 'daily_pages', 'daily_sources', 'daily_campaigns', 'daily_devices', 'daily_geo', 'daily_events', 'daily_plugins', 'daily_flagged', 'daily_online', 'daily_entry_sources', 'monthly_visitors', 'daily_excluded',
  ];

  public function run(): array {
    $processor = $this->og->load('handler', 'analytics:processor');
    if ($this->og->throttle->hit($processor::LOCK, 1, 300) > 0) {
      return ['status' => 'busy'];
    }
    try {
      $track = $this->og->load('handler', 'analytics:track');
      $queue = 0;
      foreach (['jsonl', 'processing'] as $ext) {
        foreach ($this->og->file->files($this->og->storage($track::QUEUE), "tracking-*.{$ext}") as $file) {
          $queue += (int) $this->og->file->delete($file);
        }
      }

      $prefix = $this->og->db->prefixFor('app');
      foreach (self::TABLES as $table) {
        $this->og->db->raw("TRUNCATE TABLE {$prefix}{$table}");
      }
      $this->og->helper('analytics:state')->forget('history');

      if (function_exists('delete_post_meta_by_key')) {
        $postViews = $this->og->load('handler', 'analytics:post-views');
        delete_post_meta_by_key($postViews::META);
      }

      $this->og->log->info('estadísticas reiniciadas', ['queue_files' => $queue], ['module' => 'analytics-reset']);
      return ['status' => 'ok', 'tables' => count(self::TABLES), 'queue' => $queue];
    } finally {
      $this->og->throttle->clear($processor::LOCK);
    }
  }
}

