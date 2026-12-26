<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\History;

defined('ABSPATH') || exit;

final class StatifySource extends Source {

  public function slug(): string { return 'statify'; }
  public function name(): string { return 'Statify'; }
  protected function tables(): array { return ['statify']; }

  public function range(): ?array {
    $r = $this->q('SELECT MIN(created) AS a, MAX(created) AS b FROM ' . $this->t('statify'))[0] ?? [];
    return !empty($r['a']) ? ['from' => substr($r['a'], 0, 10), 'to' => substr($r['b'], 0, 10)] : null;
  }

  public function day(string $day, string $from, string $to): array {
    $t = $this->t('statify');
    $n = (int) ($this->q("SELECT COUNT(*) AS n FROM {$t} WHERE created = ?", [$day])[0]['n'] ?? 0);
    $pages = array_map(fn ($r) => ['url' => $this->url((string) $r['target']), 'title' => null, 'views' => (int) $r['n'], 'visits' => (int) $r['n']],
      $this->q("SELECT target, COUNT(*) AS n FROM {$t} WHERE created = ? GROUP BY target", [$day]));
    $refs = array_map(static fn ($r) => ['url' => (string) $r['referrer'], 'visits' => (int) $r['n'], 'views' => (int) $r['n']],
      $this->q("SELECT COALESCE(referrer, '') AS referrer, COUNT(*) AS n FROM {$t} WHERE created = ? GROUP BY referrer", [$day]));
    return ['totals' => ['views' => $n, 'visits' => $n, 'visitors' => $n], 'pages' => $pages, 'refs' => $refs, 'devices' => [], 'geo' => []];
  }
}
