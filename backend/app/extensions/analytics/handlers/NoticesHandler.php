<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class NoticesHandler implements OgAware {
  use OgAwareTrait;

  public const GEO = 'analytics-geo';

  public function forPage(): array {
    $out = [];
    if (function_exists('onlygrow_analytics_can_manage') && onlygrow_analytics_can_manage()) {
      $geo = $this->geo();
      if ($geo) {
        $out[] = $geo;
      }
    }
    $journey = $this->og->helper('analytics:journey');
    return array_merge($out, $this->og->notices->pending([
      'version' => $journey->version(), 'installed' => $journey->installedVersion(), 'installed_at' => $journey->installedAt(),
    ]));
  }

  public function geo(): ?array {
    $s    = $this->og->handler('analytics:geo')->status();
    $base = ['id' => self::GEO, 'order' => 1, 'title' => '{{analytics.notices.geo_title}}'];
    $btn  = static fn (string $label) => [['label' => $label, 'primary' => true, 'onClick' => 'ogAnalyticsNotices.geoDownload']];
    return match ($s['state']) {
      'queued', 'downloading' => $base + ['notice' => 'info', 'text' => '{{analytics.notices.geo_downloading}}', 'loading' => true],
      'failed'                => $base + ['notice' => 'error', 'text' => '{{analytics.notices.geo_failed}}',
                                          'buttons' => $btn('{{analytics.notices.geo_retry}}')],
      'missing'               => $base + ['notice' => 'warning', 'text' => '{{analytics.notices.geo_missing}}',
                                          'buttons' => $btn('{{analytics.notices.geo_download}}')],
      default                 => null,
    };
  }
}

