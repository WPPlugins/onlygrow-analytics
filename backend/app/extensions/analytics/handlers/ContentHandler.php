<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class ContentHandler implements OgAware {
  use OgAwareTrait;

  public const SORT = ['n', 'posts', 'vpp', 'g_views'];
  private const CHUNK = 1000;

  public function lists(): array {
    if (!function_exists('get_taxonomies')) {
      return [];
    }
    $out = [];
    foreach (get_taxonomies(['public' => true], 'objects') as $tax) {
      if ($tax->name !== 'post_format') {
        $out[] = ['value' => (string) $tax->name, 'label' => (string) $tax->labels->name];
      }
    }
    return $out;
  }

  public function run(string $period, string $list, int $limit = 15, int $page = 0, string $sort = '', string $dir = 'desc', bool $growth = false): array {
    $r      = $this->og->handler('analytics:stats')->ranges($period);
    $taxes  = array_column($this->lists(), 'value');
    $list   = in_array($list, array_merge(['types', 'author'], $taxes), true) ? $list : 'category';
    $limit  = max(1, min(100, $limit));
    $empty  = ['period' => $r['period'], 'list' => $list, 'visits' => 0, 'rows' => []];
    if (!function_exists('get_post_types')) {
      return $page > 0 ? $empty + ['total' => 0, 'per_page' => $limit, 'current_page' => 1, 'last_page' => 1] : $empty;
    }
    $now  = $this->pageViews($r['range']);
    $prev = $growth ? $this->pageViews($r['prev']) : [];
    $post = $this->posts(array_keys($now + $prev));
    $grp  = $this->groups(array_values(array_unique(array_values($post))), $list);

    $rows = [];
    foreach ([[$now, 'n'], [$prev, 'p']] as [$set, $col]) {
      foreach ($set as $rid => $views) {
        $pid = $post[$rid] ?? 0;
        foreach ($grp[$pid] ?? [] as $key => $name) {
          $rows[$key] ??= ['key' => (string) $key, 'name' => $name, 'n' => 0, 'p' => 0, 'ids' => []];
          $rows[$key][$col] += $views;
          if ($col === 'n' && $views > 0) {
            $rows[$key]['ids'][$pid] = true;
          }
        }
      }
    }
    $total = 0;
    $out   = [];
    foreach ($rows as $x) {
      if ($x['n'] <= 0) {
        continue;
      }
      $posts = count($x['ids']);
      $row   = ['key' => $x['key'], 'name' => $x['name'], 'n' => $x['n'], 'posts' => $posts, 'vpp' => $posts ? round($x['n'] / $posts, 2) : null];
      if ($growth) {
        $row += ['p_views' => $x['p'], 'g_views' => $x['p'] > 0 ? round(($x['n'] - $x['p']) / $x['p'] * 100, 1) : null];
      }
      $out[] = $row;
      $total += $x['n'];
    }
    $sort = in_array($sort, self::SORT, true) ? $sort : 'n';
    $m    = $dir === 'asc' ? 1 : -1;
    $val  = fn (array $x) => $sort === 'g_views' ? (($x['p_views'] ?? 0) >= StatsHandler::GROWTH_MIN ? $x['g_views'] : null) : $x[$sort];
    usort($out, function (array $a, array $b) use ($val, $m) {
      $x = $val($a);
      $y = $val($b);
      if ($x === null || $y === null) {
        return ($x === null) <=> ($y === null) ?: $b['n'] <=> $a['n'];
      }
      return $m * ($x <=> $y) ?: $b['n'] <=> $a['n'] ?: strcmp($a['name'], $b['name']);
    });
    $res = ['period' => $r['period'], 'list' => $list, 'visits' => $total];
    if ($page < 1) {
      return $res + ['total' => $total, 'rows' => array_slice($out, 0, $limit)];
    }
    $last = max(1, (int) ceil(count($out) / $limit));
    $page = min($page, $last);
    return $res + ['total' => count($out), 'per_page' => $limit, 'current_page' => $page, 'last_page' => $last,
      'rows' => array_slice($out, ($page - 1) * $limit, $limit)];
  }

  private function pageViews(array $range): array {
    $out = [];
    $add = function (array $rows) use (&$out): void {
      foreach ($rows as $r) {
        $out[(int) $r['k']] = ($out[(int) $r['k']] ?? 0) + (int) $r['v'];
      }
    };
    if ($range['days']) {
      [$in, $binds] = $this->og->handler('analytics:range')->inDays($range['days']);
      $add($this->og->db->raw(
        "SELECT dp.resource_id AS k, SUM(dp.views) AS v FROM {$this->t('daily_pages')} dp WHERE dp.date IN ({$in}){$this->clean('dp')} GROUP BY dp.resource_id", $binds
      ));
    }
    foreach ($range['detail'] as [$from, $to]) {
      $add($this->og->db->raw(
        "SELECT v.resource_id AS k, COUNT(*) AS v FROM {$this->t('views')} v
         WHERE v.viewed_at >= ? AND v.viewed_at < ?{$this->clean('v')}{$this->og->handler('analytics:segment')->on('views', 'v')} GROUP BY v.resource_id", [$from, $to]
      ));
    }
    return $out;
  }

  private function posts(array $ids): array {
    $out = [];
    foreach (array_chunk(array_values(array_filter(array_map('intval', $ids))), self::CHUNK) as $part) {
      foreach ($this->og->db->raw(
        "SELECT id, post_id FROM {$this->t('resources')} WHERE id IN (" . implode(', ', array_fill(0, count($part), '?')) . ') AND post_id > 0', $part
      ) as $r) {
        $out[(int) $r['id']] = (int) $r['post_id'];
      }
    }
    return $out;
  }

  private function groups(array $posts, string $list): array {
    global $wpdb;
    $out = [];
    foreach (array_chunk(array_values(array_filter($posts)), self::CHUNK) as $part) {
      $in = implode(', ', array_fill(0, count($part), '?'));
      if ($list === 'types' || $list === 'author') {
        foreach ($this->og->db->raw("SELECT ID AS id, post_type AS type, post_author AS author FROM {$wpdb->posts} WHERE ID IN ({$in})", $part) as $r) {
          if ($list === 'types') {
            $obj = get_post_type_object((string) $r['type']);
            $out[(int) $r['id']] = [(string) $r['type'] => $obj ? (string) $obj->labels->name : (string) $r['type']];
          } elseif ((int) $r['author'] > 0) {
            $user = get_userdata((int) $r['author']);
            $out[(int) $r['id']] = [(string) $r['author'] => $user ? (string) $user->display_name : '#' . (int) $r['author']];
          }
        }
        continue;
      }
      foreach ($this->og->db->raw(
        "SELECT tr.object_id AS id, tt.term_taxonomy_id AS k, t.name AS name
         FROM {$wpdb->term_relationships} tr
         JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = ?
         JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
         WHERE tr.object_id IN ({$in})", array_merge([$list], $part)
      ) as $r) {
        $out[(int) $r['id']][(string) $r['k']] = (string) $r['name'];
      }
    }
    return $out;
  }

  private function clean(string $alias = ''): string {
    return $this->og->helper('analytics:flag')->clean($alias);
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

