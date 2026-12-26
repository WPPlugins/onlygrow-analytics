<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\Daily;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class CampaignsHandler implements OgAware {
  use OgAwareTrait;

  public const TABLE = 'daily_campaigns';

  public function aggregate(string $day, string $from, string $to): void {
    $t = fn (string $name) => $this->og->db->prefixFor('app') . $name;
    $this->og->db->raw("DELETE FROM {$t(self::TABLE)} WHERE date = ?", [$day]);
    $this->og->db->raw("
      INSERT INTO {$t(self::TABLE)} (date, flag, source, medium, campaign, term, content, visits, views, bounces, duration)
      SELECT ?, s.flag,
        LEFT(COALESCE(s.utm_source, ''), 100) AS so, LEFT(COALESCE(s.utm_medium, ''), 100) AS me,
        LEFT(COALESCE(s.utm_campaign, ''), 150) AS ca, LEFT(COALESCE(s.utm_term, ''), 100) AS te,
        LEFT(COALESCE(s.utm_content, ''), 100) AS co,
        COUNT(*), COALESCE(SUM(s.pageviews), 0), COALESCE(SUM(s.is_bounce), 0), COALESCE(SUM(s.duration), 0)
      FROM {$t('sessions')} s
      WHERE s.started_at >= ? AND s.started_at < ?
        AND (s.utm_source IS NOT NULL OR s.utm_medium IS NOT NULL OR s.utm_campaign IS NOT NULL
          OR s.utm_term IS NOT NULL OR s.utm_content IS NOT NULL)
      GROUP BY s.flag, so, me, ca, te, co
    ", [$day, $from, $to]);
  }
}

