<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\Daily;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class SourcesHandler implements OgAware {
  use OgAwareTrait;

  public const TABLE = 'daily_sources';

  public function aggregate(string $day, string $from, string $to): void {
    $t      = fn (string $name) => $this->og->db->prefixFor('app') . $name;
    $helper = $this->og->helper('analytics:source');
    [$ch, $chParams]   = $helper->channelSql();
    [$src, $srcParams] = $helper->sourceSql();

    $this->og->db->raw("DELETE FROM {$t(self::TABLE)} WHERE date = ?", [$day]);
    $this->og->db->raw("
      INSERT INTO {$t(self::TABLE)} (date, flag, channel, source, visits, views, bounces, duration)
      SELECT ?, s.flag, LEFT({$ch}, 40) AS ch, LEFT(COALESCE({$src}, ''), 190) AS src, COUNT(*),
        COALESCE(SUM(s.pageviews), 0), COALESCE(SUM(s.is_bounce), 0), COALESCE(SUM(s.duration), 0)
      FROM {$t('sessions')} s LEFT JOIN {$t('referrers')} r ON r.id = s.referrer_id
      WHERE s.started_at >= ? AND s.started_at < ?
      GROUP BY s.flag, ch, src
    ", array_merge([$day], $chParams, $srcParams, [$from, $to]));
  }
}

