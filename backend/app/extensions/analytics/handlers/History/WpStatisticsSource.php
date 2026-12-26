<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\History;

defined('ABSPATH') || exit;

final class WpStatisticsSource extends Source {

  public function slug(): string { return 'wp-statistics'; }
  public function name(): string { return 'WP Statistics'; }
  protected function tables(): array { return ['statistics_visitor', 'statistics_pages']; }

  public function available(): bool {
    if (!$this->exists('statistics_visitor')) {
      return false;
    }
    foreach (['statistics_visitor', 'statistics_pages', 'statistics_summary_totals'] as $t) {
      if ($this->exists($t) && $this->q('SELECT 1 AS x FROM ' . $this->t($t) . ' LIMIT 1')) {
        return true;
      }
    }
    return false;
  }

  public function range(): ?array {
    $parts = ['SELECT MIN(last_counter) AS a, MAX(last_counter) AS b FROM ' . $this->t('statistics_visitor')];
    if ($this->exists('statistics_summary_totals')) {
      $parts[] = 'SELECT MIN(date), MAX(date) FROM ' . $this->t('statistics_summary_totals');
    }
    $r = $this->q('SELECT MIN(a) AS a, MAX(b) AS b FROM (' . implode(' UNION ALL ', $parts) . ') x')[0] ?? [];
    return !empty($r['a']) ? ['from' => substr($r['a'], 0, 10), 'to' => substr($r['b'], 0, 10)] : null;
  }

  public function day(string $day, string $from, string $to): array {
    $v = $this->t('statistics_visitor');
    $t = $this->q("SELECT COUNT(*) AS visitors, COALESCE(SUM(hits), 0) AS views FROM {$v} WHERE last_counter = ?", [$day])[0];
    $totals = ['views' => (int) $t['views'], 'visits' => (int) $t['visitors'], 'visitors' => (int) $t['visitors']];
    if ($totals['visitors'] === 0 && $this->exists('statistics_summary_totals')) {
      $s = $this->q('SELECT COALESCE(SUM(visitors), 0) AS visitors, COALESCE(SUM(views), 0) AS views FROM ' . $this->t('statistics_summary_totals') . ' WHERE date = ?', [$day])[0];
      $totals = ['views' => (int) $s['views'], 'visits' => (int) $s['visitors'], 'visitors' => (int) $s['visitors']];
    }
    $pages = array_map(fn ($r) => ['url' => $this->url((string) $r['uri']), 'title' => null, 'views' => (int) $r['views'], 'visits' => 0],
      $this->q('SELECT uri, SUM(count) AS views FROM ' . $this->t('statistics_pages') . ' WHERE date = ? GROUP BY uri', [$day]));
    $refs = array_map(static fn ($r) => ['url' => (string) $r['referred'], 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
      $this->q("SELECT COALESCE(referred, '') AS referred, COUNT(*) AS visits, COALESCE(SUM(hits), 0) AS views FROM {$v} WHERE last_counter = ? GROUP BY referred", [$day]));
    $devices = array_map(fn ($r) => $this->device((string) $r['device'], (string) $r['agent'], (string) $r['platform']) + ['visits' => (int) $r['visits'], 'views' => (int) $r['views']],
      $this->q("SELECT COALESCE(device, '') AS device, COALESCE(agent, '') AS agent, COALESCE(platform, '') AS platform, COUNT(*) AS visits, COALESCE(SUM(hits), 0) AS views FROM {$v} WHERE last_counter = ? GROUP BY device, agent, platform", [$day]));
    $geo = array_map(static fn ($r) => ['cc' => strtoupper((string) $r['location']), 'region' => (string) $r['region'], 'city' => (string) $r['city'], 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
      $this->q("SELECT COALESCE(location, '') AS location, COALESCE(region, '') AS region, COALESCE(city, '') AS city, COUNT(*) AS visits, COALESCE(SUM(hits), 0) AS views FROM {$v} WHERE last_counter = ? GROUP BY location, region, city", [$day]));
    return compact('totals', 'pages', 'refs', 'devices', 'geo');
  }
}
