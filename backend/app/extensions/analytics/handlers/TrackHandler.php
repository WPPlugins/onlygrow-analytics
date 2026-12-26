<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;
use OgRequest;
use OnlygrowAnalytics\App\Analytics\Lib\Collector;

final class TrackHandler implements OgAware {
  use OgAwareTrait;

  public const QUEUE = 'analytics/queue';

  public function receive(mixed $data, OgRequest|array $server): int {
    require_once $this->og->appDir('extensions/analytics/lib/Collector.php');
    return Collector::collect($data, is_array($server) ? $server : $_SERVER, $this->og->helper('analytics:settings')->collectConfig());
  }
}

