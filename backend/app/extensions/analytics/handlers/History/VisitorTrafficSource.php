<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\History;

defined('ABSPATH') || exit;

final class VisitorTrafficSource extends Source {

  public function __construct(\Og $og) {
    parent::__construct($og);
    $this->unprefixed = !$this->existsPrefixed('ahc_hits');
  }

  public function slug(): string { return 'visitors-traffic-real-time-statistics'; }
  public function name(): string { return 'Visitor Traffic'; }
  protected function tables(): array { return ['ahc_hits']; }

  private function existsPrefixed(string $name): bool {
    global $wpdb;
    return (bool) $this->og->db->raw('SHOW TABLES LIKE ?', [($wpdb->prefix ?? 'wp_') . $name]);
  }

  public function range(): ?array {
    $r = $this->q('SELECT MIN(hit_date) AS a, MAX(hit_date) AS b FROM ' . $this->t('ahc_hits'))[0] ?? [];
    return !empty($r['a']) ? ['from' => substr($r['a'], 0, 10), 'to' => substr($r['b'], 0, 10)] : null;
  }

  public function day(string $day, string $from, string $to): array {
    $h = $this->t('ahc_hits');
    $t = $this->q("SELECT COUNT(*) AS views, COUNT(DISTINCT hit_ip_address) AS visitors FROM {$h} WHERE hit_date = ?", [$day])[0];
    $totals = ['views' => (int) $t['views'], 'visits' => (int) $t['visitors'], 'visitors' => (int) $t['visitors']];
    $pages = array_map(fn ($r) => ['url' => $this->url('/' . ltrim((string) $r['uri'], '/')), 'title' => $r['title'] !== null ? (string) $r['title'] : null, 'views' => (int) $r['views'], 'visits' => (int) $r['visits']],
      $this->q("SELECT COALESCE(hit_request_uri, '') AS uri, MAX(hit_page_title) AS title, COUNT(*) AS views, COUNT(DISTINCT hit_ip_address) AS visits FROM {$h} WHERE hit_date = ? GROUP BY uri", [$day]));
    $refs = array_map(static fn ($r) => ['url' => (string) $r['ref'], 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
      $this->q("SELECT ref, COUNT(*) AS visits, SUM(n) AS views FROM (SELECT hit_ip_address, MIN(COALESCE(hit_referer, '')) AS ref, COUNT(*) AS n FROM {$h} WHERE hit_date = ? GROUP BY hit_ip_address) v GROUP BY ref", [$day]));
    $devices = [];
    foreach ($this->q("SELECT COALESCE(hit_user_agent, '') AS ua, COUNT(DISTINCT hit_ip_address) AS visits, COUNT(*) AS views FROM {$h} WHERE hit_date = ? GROUP BY ua", [$day]) as $r) {
      $devices[] = $this->uaDevice((string) $r['ua']) + ['visits' => (int) $r['visits'], 'views' => (int) $r['views']];
    }
    $geo = [];
    if ($this->exists('ahc_countries')) {
      $geo = array_map(static fn ($r) => ['cc' => strtoupper((string) $r['cc']) === 'XX' ? '' : strtoupper((string) $r['cc']), 'region' => '', 'city' => '', 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
        $this->q("SELECT COALESCE(c.ctr_internet_code, '') AS cc, COUNT(DISTINCT h.hit_ip_address) AS visits, COUNT(*) AS views
          FROM {$h} h LEFT JOIN {$this->t('ahc_countries')} c ON c.ctr_id = h.ctr_id WHERE h.hit_date = ? GROUP BY cc", [$day]));
    }
    return compact('totals', 'pages', 'refs', 'devices', 'geo');
  }
}
