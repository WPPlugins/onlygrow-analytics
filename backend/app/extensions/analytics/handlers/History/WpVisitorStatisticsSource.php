<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\History;

defined('ABSPATH') || exit;

final class WpVisitorStatisticsSource extends Source {

  private const P = 'wsm_';

  public function slug(): string { return 'wp-stats-manager'; }
  public function name(): string { return 'WP Visitor Statistics'; }
  protected function tables(): array { return [self::P . 'logVisit', self::P . 'logUniqueVisit', self::P . 'url_log']; }

  public function range(): ?array {
    $r = $this->q('SELECT MIN(serverTime) AS a, MAX(serverTime) AS b FROM ' . $this->t(self::P . 'logVisit'))[0] ?? [];
    return !empty($r['a']) ? ['from' => $this->dayOfUtc($r['a']), 'to' => $this->dayOfUtc($r['b'])] : null;
  }

  public function day(string $day, string $from, string $to): array {
    $p = fn (string $n) => $this->t(self::P . $n);
    $views = (int) ($this->q("SELECT COUNT(*) AS n FROM {$p('logVisit')} WHERE serverTime >= ? AND serverTime < ?", [$from, $to])[0]['n'] ?? 0);
    $uv = "{$p('logUniqueVisit')} v WHERE v.firstActionVisitTime >= ? AND v.firstActionVisitTime < ?";
    $t = $this->q("SELECT COUNT(*) AS visits, COUNT(DISTINCT v.visitorId) AS visitors FROM {$uv}", [$from, $to])[0];
    $totals = ['views' => $views, 'visits' => (int) $t['visits'], 'visitors' => (int) $t['visitors']];

    $pages = array_map(static fn ($r) => ['url' => (string) $r['proto'] . (string) $r['url'], 'title' => $r['title'] !== null ? (string) $r['title'] : null, 'views' => (int) $r['views'], 'visits' => (int) $r['visits']],
      $this->q("SELECT COALESCE(u.protocol, 'https://') AS proto, u.url, MAX(u.title) AS title, COUNT(*) AS views, COUNT(DISTINCT l.visitId) AS visits
        FROM {$p('logVisit')} l JOIN {$p('url_log')} u ON u.id = l.URLId WHERE l.serverTime >= ? AND l.serverTime < ? AND COALESCE(u.url, '') <> '' GROUP BY proto, u.url", [$from, $to]));
    $refs = array_map(static fn ($r) => ['url' => $r['url'] !== '' ? (string) $r['proto'] . (string) $r['url'] : '', 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
      $this->q("SELECT COALESCE(u.protocol, 'https://') AS proto, COALESCE(u.url, '') AS url, COUNT(*) AS visits, COALESCE(SUM(v.visitTotalActions), 0) AS views
        FROM {$p('logUniqueVisit')} v LEFT JOIN {$p('url_log')} u ON u.id = v.refererUrlId
        WHERE v.firstActionVisitTime >= ? AND v.firstActionVisitTime < ? GROUP BY proto, url", [$from, $to]));
    $devices = [];
    if ($this->exists(self::P . 'browsers') && $this->exists(self::P . 'oSystems')) {
      $devices = array_map(fn ($r) => $this->device((string) $r['type'], (string) $r['browser'], (string) $r['os']) + ['visits' => (int) $r['visits'], 'views' => (int) $r['views']],
        $this->q("SELECT COALESCE(NULLIF(v.deviceType, '0'), '') AS type, COALESCE(b.name, '') AS browser, COALESCE(o.name, '') AS os,
            COUNT(*) AS visits, COALESCE(SUM(v.visitTotalActions), 0) AS views
          FROM {$p('logUniqueVisit')} v LEFT JOIN {$p('browsers')} b ON b.id = v.browserId LEFT JOIN {$p('oSystems')} o ON o.id = v.oSystemId
          WHERE v.firstActionVisitTime >= ? AND v.firstActionVisitTime < ? GROUP BY type, browser, os", [$from, $to]));
    }
    $geo = [];
    if ($this->exists(self::P . 'countries')) {
      $geo = array_map(static fn ($r) => ['cc' => strtoupper((string) $r['cc']), 'region' => '', 'city' => (string) $r['city'], 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
        $this->q("SELECT COALESCE(c.alpha2Code, '') AS cc, COALESCE(v.city, '') AS city, COUNT(*) AS visits, COALESCE(SUM(v.visitTotalActions), 0) AS views
          FROM {$p('logUniqueVisit')} v LEFT JOIN {$p('countries')} c ON c.id = v.countryId
          WHERE v.firstActionVisitTime >= ? AND v.firstActionVisitTime < ? GROUP BY cc, city", [$from, $to]));
    }
    return compact('totals', 'pages', 'refs', 'devices', 'geo');
  }
}
