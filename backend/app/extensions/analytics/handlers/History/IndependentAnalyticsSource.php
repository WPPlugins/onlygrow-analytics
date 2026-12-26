<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\History;

defined('ABSPATH') || exit;

final class IndependentAnalyticsSource extends Source {

  private const P = 'independent_analytics_';

  public function slug(): string { return 'independent-analytics'; }
  public function name(): string { return 'Independent Analytics'; }
  protected function tables(): array { return [self::P . 'views', self::P . 'sessions', self::P . 'resources']; }

  public function range(): ?array {
    $r = $this->q('SELECT MIN(viewed_at) AS a, MAX(viewed_at) AS b FROM ' . $this->t(self::P . 'views'))[0] ?? [];
    return !empty($r['a']) ? ['from' => $this->dayOfUtc($r['a']), 'to' => $this->dayOfUtc($r['b'])] : null;
  }

  public function day(string $day, string $from, string $to): array {
    $p = fn (string $n) => $this->t(self::P . $n);
    $views = (int) ($this->q("SELECT COUNT(*) AS n FROM {$p('views')} WHERE viewed_at >= ? AND viewed_at < ?", [$from, $to])[0]['n'] ?? 0);
    $s = $this->q("SELECT COUNT(*) AS visits, COUNT(DISTINCT visitor_id) AS visitors FROM {$p('sessions')} WHERE created_at >= ? AND created_at < ?", [$from, $to])[0];
    $totals = ['views' => $views, 'visits' => (int) $s['visits'], 'visitors' => (int) $s['visitors']];

    $pages = array_map(static fn ($r) => ['url' => (string) $r['url'], 'title' => $r['title'] !== null ? (string) $r['title'] : null, 'views' => (int) $r['views'], 'visits' => (int) $r['visits']],
      $this->q("SELECT r.cached_url AS url, MAX(r.cached_title) AS title, COUNT(*) AS views, COUNT(DISTINCT v.session_id) AS visits
        FROM {$p('views')} v JOIN {$p('resources')} r ON r.id = v.resource_id
        WHERE v.viewed_at >= ? AND v.viewed_at < ? AND r.cached_url IS NOT NULL GROUP BY r.cached_url", [$from, $to]));

    $refs = $devices = $geo = [];
    if ($this->exists(self::P . 'referrers')) {
      $refs = array_map(static fn ($r) => ['url' => $r['domain'] !== '' ? 'https://' . $r['domain'] . '/' : '', 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
        $this->q("SELECT COALESCE(rf.domain, '') AS domain, COUNT(*) AS visits, COALESCE(SUM(s.total_views), 0) AS views
          FROM {$p('sessions')} s LEFT JOIN {$p('referrers')} rf ON rf.id = s.referrer_id
          WHERE s.created_at >= ? AND s.created_at < ? GROUP BY domain", [$from, $to]));
    }
    if ($this->exists(self::P . 'device_types') && $this->exists(self::P . 'device_oss') && $this->exists(self::P . 'device_browsers')) {
      $devices = array_map(fn ($r) => $this->device((string) $r['type'], (string) $r['browser'], (string) $r['os']) + ['visits' => (int) $r['visits'], 'views' => (int) $r['views']],
        $this->q("SELECT COALESCE(dt.device_type, '') AS type, COALESCE(db.device_browser, '') AS browser, COALESCE(dos.device_os, '') AS os,
            COUNT(*) AS visits, COALESCE(SUM(s.total_views), 0) AS views
          FROM {$p('sessions')} s
          LEFT JOIN {$p('device_types')} dt ON dt.device_type_id = s.device_type_id
          LEFT JOIN {$p('device_browsers')} db ON db.device_browser_id = s.device_browser_id
          LEFT JOIN {$p('device_oss')} dos ON dos.device_os_id = s.device_os_id
          WHERE s.created_at >= ? AND s.created_at < ? GROUP BY type, browser, os", [$from, $to]));
    }
    if ($this->exists(self::P . 'countries')) {
      $city = $this->exists(self::P . 'cities');
      $geo = array_map(static fn ($r) => ['cc' => strtoupper((string) $r['cc']), 'region' => (string) $r['region'], 'city' => (string) $r['city'], 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
        $this->q("SELECT COALESCE(c.country_code, '') AS cc, " . ($city ? "COALESCE(ci.subdivision, '') AS region, COALESCE(ci.city, '') AS city" : "'' AS region, '' AS city") . ",
            COUNT(*) AS visits, COALESCE(SUM(s.total_views), 0) AS views
          FROM {$p('sessions')} s LEFT JOIN {$p('countries')} c ON c.country_id = s.country_id
          " . ($city ? "LEFT JOIN {$p('cities')} ci ON ci.city_id = s.city_id" : '') . "
          WHERE s.created_at >= ? AND s.created_at < ? GROUP BY cc, region, city", [$from, $to]));
    }
    return compact('totals', 'pages', 'refs', 'devices', 'geo');
  }
}
