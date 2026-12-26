<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\Daily;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class OnlineHandler implements OgAware {
  use OgAwareTrait;

  public const TABLE = 'daily_online';

  public function aggregate(string $day, string $from, string $to): void {
    $table = $this->og->db->prefixFor('app') . self::TABLE;
    $zone  = $this->og->helper('analytics:time')->dayZone();
    $this->og->db->raw("DELETE FROM {$table} WHERE date = ?", [$day]);
    $binds = [];
    foreach ($this->og->handler('analytics:online-peak')->hourly($from, $to, $zone) as $hour => [$peak, $all]) {
      if (substr($hour, 0, 10) === $day) {
        array_push($binds, $day, (int) substr($hour, 11, 2), min(65535, $peak), min(65535, $all));
      }
    }
    if ($binds) {
      $this->og->db->raw(
        "INSERT INTO {$table} (date, hour, peak, peak_all) VALUES " . implode(', ', array_fill(0, count($binds) / 4, '(?, ?, ?, ?)')),
        $binds
      );
    }
  }
}

