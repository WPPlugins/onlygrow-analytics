<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\History;

defined('ABSPATH') || exit;

final class MatomoSource extends Source {

  private const P = 'matomo_';
  private const DEVICES = [0 => 'Desktop', 1 => 'Mobile', 2 => 'Tablet', 3 => 'Mobile', 4 => 'Console', 5 => 'TV', 6 => 'Car', 10 => 'Mobile', 12 => 'Mobile'];
  private const BROWSERS = ['CH' => 'Chrome', 'CM' => 'Chrome', 'CI' => 'Chrome', 'CR' => 'Chromium', 'FF' => 'Firefox', 'FM' => 'Firefox',
    'SF' => 'Safari', 'MF' => 'Safari', 'PS' => 'Edge', 'IE' => 'IE', 'OP' => 'Opera', 'OM' => 'Opera', 'SB' => 'Samsung Internet',
    'BR' => 'Brave', 'YA' => 'Yandex', 'UC' => 'UC Browser', 'VI' => 'Vivaldi', 'DD' => 'DuckDuckGo', 'HC' => 'Headless Chrome'];
  private const OS = ['WIN' => 'Windows', 'MAC' => 'macOS', 'LIN' => 'Linux', 'UBT' => 'Linux', 'FED' => 'Linux', 'AND' => 'Android',
    'IOS' => 'iOS', 'IPA' => 'iPadOS', 'COS' => 'ChromeOS', 'WPH' => 'Windows Phone'];
  private const PREFIX = [0 => 'http://', 1 => 'http://www.', 2 => 'https://', 3 => 'https://www.'];

  public function slug(): string { return 'matomo'; }
  public function name(): string { return 'Matomo'; }
  protected function tables(): array { return [self::P . 'log_visit', self::P . 'log_link_visit_action', self::P . 'log_action']; }

  public function range(): ?array {
    $r = $this->q('SELECT MIN(visit_first_action_time) AS a, MAX(visit_last_action_time) AS b FROM ' . $this->t(self::P . 'log_visit'))[0] ?? [];
    return !empty($r['a']) ? ['from' => $this->dayOfUtc($r['a']), 'to' => $this->dayOfUtc($r['b'])] : null;
  }

  public function day(string $day, string $from, string $to): array {
    $p = fn (string $n) => $this->t(self::P . $n);
    $views = "{$p('log_link_visit_action')} a JOIN {$p('log_action')} u ON u.idaction = a.idaction_url AND u.type = 1
      LEFT JOIN {$p('log_action')} n ON n.idaction = a.idaction_name WHERE a.server_time >= ? AND a.server_time < ?";
    $nViews = (int) ($this->q("SELECT COUNT(*) AS n FROM {$views}", [$from, $to])[0]['n'] ?? 0);
    $vis = "{$p('log_visit')} v WHERE v.visit_first_action_time >= ? AND v.visit_first_action_time < ?";
    $t = $this->q("SELECT COUNT(*) AS visits, COUNT(DISTINCT v.idvisitor) AS visitors FROM {$vis}", [$from, $to])[0];
    $totals = ['views' => $nViews, 'visits' => (int) $t['visits'], 'visitors' => (int) $t['visitors']];

    $pages = [];
    foreach ($this->q("SELECT u.name, u.url_prefix, MAX(n.name) AS title, COUNT(*) AS views, COUNT(DISTINCT a.idvisit) AS visits
        FROM {$views} GROUP BY u.idaction, u.name, u.url_prefix", [$from, $to]) as $r) {
      $url = (string) $r['name'];
      if (!preg_match('#^https?://#i', $url)) {
        $url = (self::PREFIX[(int) ($r['url_prefix'] ?? 2)] ?? 'https://') . $url;
      }
      $pages[] = ['url' => $url, 'title' => $r['title'] !== null ? (string) $r['title'] : null, 'views' => (int) $r['views'], 'visits' => (int) $r['visits']];
    }
    $refs = array_map(static fn ($r) => ['url' => (string) $r['ref'], 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
      $this->q("SELECT COALESCE(v.referer_url, '') AS ref, COUNT(*) AS visits, COALESCE(SUM(v.visit_total_actions), 0) AS views FROM {$vis} GROUP BY ref", [$from, $to]));
    $devices = array_map(fn ($r) => $this->device(self::DEVICES[(int) $r['dt']] ?? 'Unknown', self::BROWSERS[strtoupper((string) $r['br'])] ?? (string) $r['br'], self::OS[strtoupper((string) $r['os'])] ?? (string) $r['os'])
        + ['visits' => (int) $r['visits'], 'views' => (int) $r['views']],
      $this->q("SELECT COALESCE(v.config_device_type, -1) AS dt, COALESCE(v.config_browser_name, '') AS br, COALESCE(v.config_os, '') AS os,
          COUNT(*) AS visits, COALESCE(SUM(v.visit_total_actions), 0) AS views FROM {$vis} GROUP BY dt, br, os", [$from, $to]));
    $geo = array_map(static fn ($r) => ['cc' => strtoupper((string) $r['cc']), 'region' => (string) $r['region'], 'city' => (string) $r['city'], 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
      $this->q("SELECT COALESCE(v.location_country, '') AS cc, COALESCE(v.location_region, '') AS region, COALESCE(v.location_city, '') AS city,
          COUNT(*) AS visits, COALESCE(SUM(v.visit_total_actions), 0) AS views FROM {$vis} GROUP BY cc, region, city", [$from, $to]));
    return compact('totals', 'pages', 'refs', 'devices', 'geo');
  }
}
