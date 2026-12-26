<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\History;

defined('ABSPATH') || exit;

final class KokoSource extends Source {

  private const P = 'koko_analytics_';

  public function slug(): string { return 'koko-analytics'; }
  public function name(): string { return 'Koko Analytics'; }
  protected function tables(): array { return [self::P . 'site_stats']; }

  public function range(): ?array {
    $r = $this->q('SELECT MIN(date) AS a, MAX(date) AS b FROM ' . $this->t(self::P . 'site_stats'))[0] ?? [];
    return !empty($r['a']) ? ['from' => substr($r['a'], 0, 10), 'to' => substr($r['b'], 0, 10)] : null;
  }

  public function day(string $day, string $from, string $to): array {
    $p = fn (string $n) => $this->t(self::P . $n);
    $s = $this->q("SELECT COALESCE(SUM(visitors), 0) AS visitors, COALESCE(SUM(pageviews), 0) AS views FROM {$p('site_stats')} WHERE date = ?", [$day])[0];
    $totals = ['views' => (int) $s['views'], 'visits' => (int) $s['visitors'], 'visitors' => (int) $s['visitors']];

    $pages = [];
    if ($this->exists(self::P . 'post_stats') && $this->exists(self::P . 'paths')) {
      $pages = array_map(fn ($r) => ['url' => $this->url((string) $r['path']), 'title' => null, 'views' => (int) $r['views'], 'visits' => (int) $r['visits']],
        $this->q("SELECT pa.path, SUM(ps.pageviews) AS views, SUM(ps.visitors) AS visits FROM {$p('post_stats')} ps JOIN {$p('paths')} pa ON pa.id = ps.path_id WHERE ps.date = ? GROUP BY pa.path", [$day]));
    }
    $refs = [];
    if ($this->exists(self::P . 'referrer_stats') && $this->exists(self::P . 'referrer_labels')) {
      $refs = array_map(static fn ($r) => ['url' => preg_match('#^[a-z][a-z0-9+.-]*://#i', (string) $r['value']) ? (string) $r['value'] : 'https://' . $r['value'], 'visits' => (int) $r['visits'], 'views' => (int) $r['views']],
        $this->q("SELECT l.value, SUM(rs.unique_hits) AS visits, SUM(rs.hits) AS views FROM {$p('referrer_stats')} rs JOIN {$p('referrer_labels')} l ON l.id = rs.id WHERE rs.date = ? GROUP BY l.value", [$day]));
    }
    return ['totals' => $totals, 'pages' => $pages, 'refs' => $refs, 'devices' => [], 'geo' => []];
  }
}
