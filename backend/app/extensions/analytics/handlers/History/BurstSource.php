<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\History;

defined('ABSPATH') || exit;

final class BurstSource extends Source {

  public function slug(): string { return 'burst-statistics'; }
  public function name(): string { return 'Burst Statistics'; }
  protected function tables(): array { return ['burst_statistics', 'burst_sessions']; }

  public function range(): ?array {
    $r = $this->q('SELECT MIN(time) AS a, MAX(time) AS b FROM ' . $this->t('burst_statistics'))[0] ?? [];
    return !empty($r['a']) ? ['from' => $this->dayOf((int) $r['a']), 'to' => $this->dayOf((int) $r['b'])] : null;
  }

  public function day(string $day, string $from, string $to): array {
    $st = $this->t('burst_statistics');
    $se = $this->t('burst_sessions');
    $a  = (new \DateTimeImmutable($from, new \DateTimeZone('UTC')))->getTimestamp();
    $b  = (new \DateTimeImmutable($to, new \DateTimeZone('UTC')))->getTimestamp();
    $t  = $this->q("SELECT COUNT(*) AS views, COUNT(DISTINCT session_id) AS visits, COUNT(DISTINCT uid_id) AS visitors FROM {$st} WHERE time >= ? AND time < ?", [$a, $b])[0];
    $totals = ['views' => (int) $t['views'], 'visits' => (int) $t['visits'], 'visitors' => (int) $t['visitors']];

    $pages = array_map(fn ($r) => ['url' => $this->url((string) $r['page_url']), 'title' => null, 'views' => (int) $r['views'], 'visits' => (int) $r['visits']],
      $this->q("SELECT page_url, COUNT(*) AS views, COUNT(DISTINCT session_id) AS visits FROM {$st} WHERE time >= ? AND time < ? AND page_url <> '' GROUP BY page_url", [$a, $b]));

    $sessions = "(SELECT session_id, COUNT(*) AS views FROM {$st} WHERE time >= ? AND time < ? GROUP BY session_id) x JOIN {$se} s ON s.ID = x.session_id";
    $refs = array_map(static fn ($r) => ['url' => (string) $r['referrer'], 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
      $this->q("SELECT COALESCE(s.referrer, '') AS referrer, COUNT(*) AS visits, SUM(x.views) AS views FROM {$sessions} GROUP BY referrer", [$a, $b]));

    $devices = $geo = [];
    if ($this->exists('burst_browsers') && $this->exists('burst_platforms') && $this->exists('burst_devices')) {
      $devices = array_map(fn ($r) => $this->device((string) $r['type'], (string) $r['browser'], (string) $r['os']) + ['visits' => (int) $r['visits'], 'views' => (int) $r['views']],
        $this->q("SELECT COALESCE(d.name, '') AS type, COALESCE(br.name, '') AS browser, COALESCE(pl.name, '') AS os, COUNT(*) AS visits, SUM(x.views) AS views
          FROM {$sessions}
          LEFT JOIN {$this->t('burst_browsers')} br ON br.ID = s.browser_id
          LEFT JOIN {$this->t('burst_platforms')} pl ON pl.ID = s.platform_id
          LEFT JOIN {$this->t('burst_devices')} d ON d.ID = s.device_id
          GROUP BY type, browser, os", [$a, $b]));
    }
    if ($this->exists('burst_locations')) {
      $geo = array_map(static fn ($r) => ['cc' => strtoupper((string) $r['cc']), 'region' => (string) $r['region'], 'city' => (string) $r['city'], 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
        $this->q("SELECT COALESCE(l.country_code, '') AS cc, COALESCE(l.state, '') AS region, COALESCE(l.city, '') AS city, COUNT(*) AS visits, SUM(x.views) AS views
          FROM {$sessions} LEFT JOIN {$this->t('burst_locations')} l ON l.city_code = s.city_code
          GROUP BY cc, region, city", [$a, $b]));
    }
    return compact('totals', 'pages', 'refs', 'devices', 'geo');
  }
}
