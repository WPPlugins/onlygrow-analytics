<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\History;

defined('ABSPATH') || exit;

final class SlimStatSource extends Source {

  public function slug(): string { return 'wp-slimstat'; }
  public function name(): string { return 'SlimStat'; }
  protected function tables(): array { return ['slim_stats']; }

  private function rows(): string {
    $cols = 'dt, ip, visit_id, resource, referer, browser, platform, browser_type, country, city';
    $sql  = "SELECT {$cols} FROM {$this->t('slim_stats')}";
    if ($this->exists('slim_stats_archive')) {
      $sql .= " UNION ALL SELECT {$cols} FROM {$this->t('slim_stats_archive')}";
    }
    return "(SELECT * FROM ({$sql}) u WHERE COALESCE(u.browser_type, 0) <> 1)";
  }

  public function range(): ?array {
    $r = $this->q("SELECT MIN(dt) AS a, MAX(dt) AS b FROM {$this->rows()} x")[0] ?? [];
    return !empty($r['a']) ? ['from' => $this->dayOf((int) $r['a']), 'to' => $this->dayOf((int) $r['b'])] : null;
  }

  public function day(string $day, string $from, string $to): array {
    $a = (new \DateTimeImmutable($from, new \DateTimeZone('UTC')))->getTimestamp();
    $b = (new \DateTimeImmutable($to, new \DateTimeZone('UTC')))->getTimestamp();
    $src = "{$this->rows()} x WHERE x.dt >= ? AND x.dt < ?";
    $t = $this->q("SELECT COUNT(*) AS views, COUNT(DISTINCT x.visit_id) AS visits, COUNT(DISTINCT NULLIF(x.ip, '')) AS visitors FROM {$src}", [$a, $b])[0];
    $totals = ['views' => (int) $t['views'], 'visits' => (int) $t['visits'], 'visitors' => (int) $t['visitors']];
    $pages = array_map(fn ($r) => ['url' => $this->url((string) $r['resource']), 'title' => null, 'views' => (int) $r['views'], 'visits' => (int) $r['visits']],
      $this->q("SELECT x.resource, COUNT(*) AS views, COUNT(DISTINCT x.visit_id) AS visits FROM {$src} AND COALESCE(x.resource, '') <> '' GROUP BY x.resource", [$a, $b]));
    $refs = array_map(static fn ($r) => ['url' => (string) $r['ref'], 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
      $this->q("SELECT ref, COUNT(*) AS visits, SUM(n) AS views FROM (SELECT x.visit_id, MIN(COALESCE(x.referer, '')) AS ref, COUNT(*) AS n FROM {$src} GROUP BY x.visit_id) v GROUP BY ref", [$a, $b]));
    $devices = array_map(fn ($r) => $this->device((int) $r['bt'] === 2 ? 'Mobile' : 'Desktop', (string) $r['browser'], (string) $r['platform']) + ['visits' => (int) $r['visits'], 'views' => (int) $r['views']],
      $this->q("SELECT COALESCE(x.browser_type, 0) AS bt, COALESCE(x.browser, '') AS browser, COALESCE(x.platform, '') AS platform, COUNT(DISTINCT x.visit_id) AS visits, COUNT(*) AS views FROM {$src} GROUP BY bt, browser, platform", [$a, $b]));
    $geo = array_map(static fn ($r) => ['cc' => strtoupper((string) $r['cc']), 'region' => '', 'city' => (string) $r['city'], 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
      $this->q("SELECT COALESCE(x.country, '') AS cc, COALESCE(x.city, '') AS city, COUNT(DISTINCT x.visit_id) AS visits, COUNT(*) AS views FROM {$src} GROUP BY cc, city", [$a, $b]));
    return compact('totals', 'pages', 'refs', 'devices', 'geo');
  }
}
