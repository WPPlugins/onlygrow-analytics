<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\History;

defined('ABSPATH') || exit;

final class PostViewsCounterSource extends Source {

  public function slug(): string { return 'post-views-counter'; }
  public function name(): string { return 'Post Views Counter'; }
  protected function tables(): array { return ['post_views']; }

  public function range(): ?array {
    $r = $this->q('SELECT MIN(period) AS a, MAX(period) AS b FROM ' . $this->t('post_views') . ' WHERE type = 0')[0] ?? [];
    $f = static fn ($p) => preg_match('/^(\d{4})(\d{2})(\d{2})$/', (string) $p, $m) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
    return !empty($r['a']) && $f($r['a']) ? ['from' => $f($r['a']), 'to' => $f($r['b'])] : null;
  }

  public function day(string $day, string $from, string $to): array {
    $t = $this->t('post_views');
    $hasVisits = (bool) $this->q("SHOW COLUMNS FROM {$t} LIKE 'visits'");
    $rows = $this->q("SELECT id, SUM(count) AS views" . ($hasVisits ? ', SUM(visits) AS visits' : '') . " FROM {$t} WHERE type = 0 AND period = ? GROUP BY id", [str_replace('-', '', $day)]);
    $pages = [];
    $views = $visits = 0;
    foreach ($rows as $r) {
      $v = (int) $r['views'];
      $s = $hasVisits && (int) $r['visits'] > 0 ? (int) $r['visits'] : $v;
      $views += $v;
      $visits += $s;
      $url = function_exists('get_permalink') ? (string) get_permalink((int) $r['id']) : '';
      if ($url !== '' && $v > 0) {
        $pages[] = ['url' => $url, 'title' => function_exists('get_the_title') ? (string) get_the_title((int) $r['id']) : null, 'views' => $v, 'visits' => $s];
      }
    }
    return ['totals' => ['views' => $views, 'visits' => $visits, 'visitors' => $visits], 'pages' => $pages, 'refs' => [], 'devices' => [], 'geo' => []];
  }
}
