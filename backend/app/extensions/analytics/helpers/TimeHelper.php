<?php
namespace OnlygrowAnalytics\App\Analytics\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class TimeHelper implements OgAware {
  use OgAwareTrait;

  public function viewZone(): \DateTimeZone {
    return $this->siteZone() ?? $this->og->date->zoneFor($this->og->date->userTimezone());
  }

  public function applyToDb(): void {
    $this->og->db->setTimezone($this->viewZone()->getName());
  }

  public function dayZone(): \DateTimeZone {
    return $this->siteZone() ?? new \DateTimeZone('UTC');
  }

  public function dayBounds(string $day): array {
    $start = new \DateTimeImmutable("{$day} 00:00:00", $this->dayZone());
    $utc   = new \DateTimeZone('UTC');
    return [
      $start->setTimezone($utc)->format('Y-m-d H:i:s'),
      $start->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),
    ];
  }

  public function today(): string {
    return $this->og->date->today($this->dayZoneName());
  }

  public function dayZoneName(): string {
    return $this->dayZone()->getName();
  }

  private function siteZone(): ?\DateTimeZone {
    if (!function_exists('wp_timezone_string')) {
      return null;
    }
    if ((string) get_option('timezone_string') === '' && (float) get_option('gmt_offset') === 0.0) {
      return null;
    }
    try {
      return $this->og->date->zoneFor(wp_timezone_string());
    } catch (\Exception $e) {
      return null;
    }
  }
}

