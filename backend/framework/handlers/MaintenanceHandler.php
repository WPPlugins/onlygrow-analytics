<?php
namespace OnlyGrow\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class MaintenanceHandler implements OgAware {
  use OgAwareTrait;

  public function purgeJobs(array $payload = [], array $context = []): array {
    $days   = (int) ($payload['days'] ?? 7);
    $purged = $this->og->jobs->purge($days);

    return [
      'purged'  => $purged,
      'days'    => $days,
      'statics' => $this->og->statics->purgeExpired(''),
      'throttle' => $this->og->throttle->cleanup(),
    ];
  }

  public function rebuildStatics(array $payload = [], array $context = []): array {
    $type = trim((string) ($payload['type'] ?? ''));

    return $type !== ''
      ? $this->og->statics->rebuildAll($type)
      : ['types' => $this->og->statics->rebuildEverything()];
  }
}

