<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class SegmentHandler implements OgAware {
  use OgAwareTrait;

  public const CHANNELS = ['direct', 'organic_search', 'paid_search', 'paid_ai', 'ai_assistants', 'organic_social', 'paid_social', 'email',
                           'affiliates', 'paid_other', 'referral', 'unassigned'];
  public const UTM = ['utm_campaign', 'utm_source', 'utm_medium', 'utm_term', 'utm_content'];
  public const DIRECT = '(direct)';
  public const VALUE_LISTS = ['pages', 'referrers', 'sources', 'utm_campaign', 'utm_source', 'utm_medium', 'utm_term', 'utm_content',
                              'events', 'regions', 'cities', 'languages', 'device_types', 'os', 'browsers', 'brands', 'models', 'searches'];
  private const JOINED = [
    'regions' => ['geolocations', 'g', 'region', 'geo_id'], 'cities' => ['geolocations', 'g', 'city', 'geo_id'],
    'device_types' => ['devices', 'd', 'device_type', 'device_id'], 'os' => ['devices', 'd', 'os', 'device_id'],
    'browsers' => ['devices', 'd', 'browser', 'device_id'], 'brands' => ['devices', 'd', 'brand', 'device_id'],
    'models' => ['devices', 'd', 'model', 'device_id'],
  ];

  public const ROW_FILTERS = ['m_visits', 'm_views', 'm_ppv', 'm_duration', 'm_bounce'];

  private string $where = '';
  private int $count = 0;
  private array $rows = [];

  public function set(mixed $input): void {
    $this->where = '';
    $this->count = 0;
    $this->rows  = [];
    if ($input === '' || $input === null || $input === '[]') {
      return;
    }
    $rowMap = array_fill_keys(self::ROW_FILTERS, ['type' => 'number', 'ops' => ['gt', 'lt', 'is']]);
    foreach ($this->og->filter->normalize($input, $rowMap)['groups'] as $g) {
      foreach ($g['items'] as $it) {
        $this->rows[] = [$it['id'], $it['op'], (float) $it['value'][0]];
      }
    }
    $map  = $this->map();
    $tree = $this->og->filter->normalize($input, $map);
    $this->count = array_sum(array_map(static fn (array $g) => count($g['items']), $tree['groups']));
    $this->where = $this->count ? $this->og->filter->inline($input, $map) : '';
  }

  public function active(): bool {
    return $this->where !== '';
  }

  public function hasRows(): bool {
    return (bool) $this->rows;
  }

  public function rowSums(): bool {
    foreach ($this->rows as [$id]) {
      if ($id !== 'm_visits') {
        return true;
      }
    }
    return false;
  }

  public function keep(array $r, string $kind): bool {
    foreach ($this->rows as [$id, $op, $num]) {
      $need = ['m_views' => ['views'], 'm_ppv' => ['views'], 'm_duration' => ['duration', 'views'], 'm_bounce' => ['bounces', 'entries']][$id] ?? [];
      $miss = false;
      foreach ($need as $k) {
        if (!array_key_exists($k, $r) && !($kind === 'sessions' && $k === 'entries')) {
          $miss = true;
        }
      }
      if ($miss) {
        continue;
      }
      $n = (float) $r['n'];
      $v = match ($id) {
        'm_visits'   => $n,
        'm_views'    => (float) $r['views'],
        'm_ppv'      => $n ? $r['views'] / $n : null,
        'm_duration' => $kind === 'pages' ? ($r['views'] ? $r['duration'] / $r['views'] : null) : ($n ? $r['duration'] / $n : null),
        'm_bounce'   => $kind === 'pages' ? ($r['entries'] ? $r['bounces'] / $r['entries'] * 100 : null) : ($n ? $r['bounces'] / $n * 100 : null),
        default      => null,
      };
      if ($v === null) {
        return false;
      }
      $ok = match ($op) { 'gt' => $v > $num, 'lt' => $v < $num, default => abs($v - $num) < 0.005 };
      if (!$ok) {
        return false;
      }
    }
    return true;
  }

  public function on(string $table, string $alias = ''): string {
    if ($this->where === '') {
      return '';
    }
    $ref  = $alias !== '' ? $alias : $this->t($table);
    $sess = $this->t('sessions');
    return match ($table) {
      'sessions' => " AND {$ref}.id IN (SELECT fs.id FROM {$sess} fs WHERE " . str_replace('{s}', 'fs', $this->where) . ')',
      'visitors' => " AND {$ref}.id IN (SELECT fs.visitor_id FROM {$sess} fs WHERE " . str_replace('{s}', 'fs', $this->where) . ')',
      default    => " AND {$ref}.session_id IN (SELECT fs.id FROM {$sess} fs WHERE " . str_replace('{s}', 'fs', $this->where) . ')',
    };
  }

  public function map(): array {
    $views = $this->t('views');
    $res   = $this->t('resources');
    $ids   = static fn (array $v) => array_values(array_filter(array_map('intval', $v), static fn ($i) => $i > 0));
    $exists = static fn (string $cond, bool $not) => ($not ? 'NOT ' : '') . "EXISTS (SELECT 1 FROM {$views} fv WHERE fv.session_id = {s}.id AND {$cond})";
    $map = [
      'page' => ['ops' => ['is', 'not'], 'apply' => static function (array $c) use ($ids, $exists) {
        $list = $ids((array) $c['value']);
        return $list ? ['sql' => $exists('fv.resource_id IN (' . implode(',', $list) . ')', $c['op'] === 'not'), 'binds' => []] : null;
      }],
      'entry' => ['col' => '{s}.landing_resource_id', 'type' => 'number', 'ops' => ['is', 'not']],
      'exit'  => ['col' => "(SELECT xv.resource_id FROM {$views} xv WHERE xv.session_id = {s}.id ORDER BY xv.id DESC LIMIT 1)", 'type' => 'number', 'ops' => ['is', 'not']],
      'page_text' => ['ops' => ['contains', 'not_contains', 'is', 'starts'], 'apply' => static function (array $c) use ($exists, $res) {
        $v    = (array) ($c['value'] ?? []);
        $v    = isset($v['text']) ? $v : (array) ($v[0] ?? []);
        $text = trim((string) ($v['text'] ?? ''));
        if ($text === '') {
          return null;
        }
        $col  = ($v['field'] ?? 'url') === 'title' ? 'fr.title' : "SUBSTRING(fr.url, LOCATE('/', fr.url, LOCATE('//', fr.url) + 2))";
        $op   = (string) $c['op'];
        $like = addcslashes($text, '%_\\');
        [$cmp, $bind] = match ($op) {
          'is'     => ['= ?', $text],
          'starts' => ['LIKE ?', $like . '%'],
          default  => ['LIKE ?', '%' . $like . '%'],
        };
        $cond = "fv.resource_id IN (SELECT fr.id FROM {$res} fr WHERE {$col} {$cmp})";
        return ['sql' => $exists($cond, $op === 'not_contains'), 'binds' => [$bind]];
      }],
      'status' => ['ops' => ['is'], 'apply' => static function (array $c) use ($exists) {
        $codes = array_values(array_intersect(array_map('intval', (array) $c['value']), [404, 410]));
        return $codes ? ['sql' => $exists('fv.page_status IN (' . implode(',', $codes) . ')', false), 'binds' => []] : null;
      }],
      'url_param' => ['ops' => ['is'], 'apply' => static function (array $c) {
        $v   = (array) ($c['value'][0] ?? []);
        $key = preg_replace('/[^A-Za-z0-9_.\-]/', '', (string) ($v['key'] ?? ''));
        if ($key === '' || stripos($key, 'utm_') === 0) {
          return null;
        }
        $path = '$."' . $key . '"';
        $val  = trim((string) ($v['val'] ?? ''));
        return $val === ''
          ? ['sql' => "JSON_EXTRACT({s}.entry_params, ?) IS NOT NULL", 'binds' => [$path]]
          : ['sql' => "JSON_UNQUOTE(JSON_EXTRACT({s}.entry_params, ?)) = ?", 'binds' => [$path, $val]];
      }],
    ];
    $refs = $this->t('referrers');
    $sess = $this->t('sessions');
    $src  = $this->og->helper('analytics:source');
    $derived = static fn (string $case) => "(SELECT {$case} FROM {$sess} s LEFT JOIN {$refs} r ON r.id = s.referrer_id WHERE s.id = {s}.id)";
    $inList  = static function (string $expr, array $caseBinds, array $c, ?array $allowed = null): ?array {
      $vals = array_values(array_map(static fn ($v) => $v === self::DIRECT ? '' : (string) $v, (array) $c['value']));
      if ($allowed !== null) {
        $vals = array_values(array_intersect($vals, $allowed));
      }
      if (!$vals) {
        return null;
      }
      $in = implode(',', array_fill(0, count($vals), '?'));
      return ['sql' => $expr . ($c['op'] === 'not' ? ' NOT' : '') . " IN ({$in})", 'binds' => array_merge($caseBinds, $vals)];
    };
    [$chSql, $chBinds]   = $src->channelSql();
    [$srcSql, $srcBinds] = $src->sourceSql();
    $map['referrer'] = ['col' => "(SELECT fr.domain FROM {$refs} fr WHERE fr.id = {s}.referrer_id)", 'ops' => ['is', 'not']];
    $map['channel']  = ['ops' => ['is', 'not'], 'apply' => static fn (array $c) => $inList($derived($chSql), $chBinds, $c, self::CHANNELS)];
    $map['source']   = ['ops' => ['is', 'not'], 'apply' => static fn (array $c) => $inList($derived($srcSql), $srcBinds, $c)];
    $map['app']      = ['ops' => ['is'], 'apply' => static function (array $c) use ($derived, $srcSql, $srcBinds) {
      $v = (string) ((array) $c['value'])[0];
      return in_array($v, ['yes', 'no'], true)
        ? ['sql' => $derived($srcSql) . ($v === 'no' ? ' NOT' : '') . " LIKE 'app:%'", 'binds' => $srcBinds] : null;
    }];
    foreach (self::UTM as $col) {
      $map[$col] = ['col' => '{s}.' . $col, 'ops' => ['is', 'not']];
    }

    $vis  = $this->t('visitors');
    $prof = $this->t('device_profiles');
    $map['bounce']       = ['col' => '{s}.is_bounce', 'values' => ['bounced' => 1, 'engaged' => 0], 'ops' => ['is']];
    $map['visitor_type'] = ['ops' => ['is'], 'apply' => static function (array $c) use ($vis) {
      $v = (string) ((array) $c['value'])[0];
      $first = "(SELECT fv.first_seen_at FROM {$vis} fv WHERE fv.id = {s}.visitor_id)";
      return in_array($v, ['new', 'returning'], true)
        ? ['sql' => $first . ($v === 'new' ? ' >= ' : ' < ') . '{s}.started_at - INTERVAL 5 SECOND', 'binds' => []] : null;
    }];
    $map['visit_n']  = ['col' => "(SELECT COUNT(*) FROM {$sess} xn WHERE xn.visitor_id = {s}.visitor_id AND xn.started_at <= {s}.started_at)", 'type' => 'number', 'ops' => ['is', 'gt', 'lt']];
    $map['duration'] = ['col' => '{s}.duration', 'type' => 'number', 'ops' => ['gt', 'lt']];
    $map['ppv']      = ['col' => '{s}.pageviews', 'type' => 'number', 'ops' => ['is', 'gt', 'lt']];
    $map['logged']   = ['ops' => ['is'], 'apply' => static function (array $c) {
      $v = (string) ((array) $c['value'])[0];
      return in_array($v, ['yes', 'no'], true) ? ['sql' => '{s}.wp_user_id IS ' . ($v === 'yes' ? 'NOT ' : '') . 'NULL', 'binds' => []] : null;
    }];
    $map['event']    = ['ops' => ['is', 'not'], 'apply' => function (array $c) {
      $vals = array_values(array_map('strval', (array) $c['value']));
      if (!$vals) {
        return null;
      }
      $in = implode(',', array_fill(0, count($vals), '?'));
      return ['sql' => ($c['op'] === 'not' ? 'NOT ' : '') . "EXISTS (SELECT 1 FROM {$this->t('events')} fe WHERE fe.session_id = {s}.id AND fe.event_type IN ({$in}))", 'binds' => $vals];
    }];
    $geo = fn (string $col) => "(SELECT fg.{$col} FROM {$this->t('geolocations')} fg WHERE fg.id = {s}.geo_id)";
    $map['continent'] = ['col' => $geo('continent_code'), 'ops' => ['is', 'not']];
    $map['country']   = ['col' => $geo('country_code'), 'ops' => ['is', 'not']];
    $map['region']    = ['col' => $geo('region'), 'ops' => ['is', 'not']];
    $map['city']      = ['col' => $geo('city'), 'ops' => ['is', 'not']];
    $map['language']  = ['col' => self::langExpr($prof, $vis, '{s}.visitor_id'), 'ops' => ['is', 'not']];
    $dev = fn (string $col) => "(SELECT fd.{$col} FROM {$this->t('devices')} fd WHERE fd.id = {s}.device_id)";
    foreach (['device' => 'device_type', 'os' => 'os', 'browser' => 'browser', 'brand' => 'brand', 'model' => 'model'] as $id => $col) {
      $map[$id] = ['col' => $dev($col), 'ops' => ['is', 'not']];
    }
    $map['screen'] = ['ops' => ['is'], 'apply' => static function (array $c) use ($prof, $vis) {
      $w = "(SELECT fp.screen_width FROM {$prof} fp JOIN {$vis} fw ON fw.visitor_token = fp.visitor_token WHERE fw.id = {s}.visitor_id LIMIT 1)";
      $or = [];
      foreach ((array) $c['value'] as $v) {
        $or[] = match ((string) $v) { 's' => "{$w} < 768", 'm' => "{$w} BETWEEN 768 AND 1279", 'l' => "{$w} >= 1280", default => null };
      }
      $or = array_filter($or);
      return $or ? ['sql' => '(' . implode(' OR ', $or) . ')', 'binds' => []] : null;
    }];
    $off = (int) round((new \DateTimeImmutable('now', $this->og->helper('analytics:time')->viewZone()))->getOffset() / 60);
    $local = "({s}.started_at + INTERVAL {$off} MINUTE)";
    $map['hour']    = ['col' => "HOUR({$local})", 'type' => 'range'];
    $map['weekday'] = ['col' => "DAYOFWEEK({$local})", 'type' => 'number', 'ops' => ['is', 'not']];

    $map['search'] = ['ops' => ['is', 'not'], 'apply' => function (array $c) use ($exists) {
      $terms = array_values(array_filter(array_map(fn ($t) => $this->searchTerm((string) $t), (array) $c['value']), 'strlen'));
      if (!$terms) {
        return null;
      }
      $list = $this->searchIds($terms);
      $cond = $list ? 'fv.resource_id IN (' . implode(',', $list) . ')' : '1 = 0';
      return ['sql' => $exists($cond, $c['op'] === 'not'), 'binds' => []];
    }];

    if (function_exists('get_post_types')) {
      global $wpdb;
      $posts = $wpdb->posts;
      $map['page_type'] = ['ops' => ['is', 'not'], 'apply' => static function (array $c) use ($res, $posts, $exists) {
        $types = array_values(array_filter((array) $c['value'], static fn ($t) => is_string($t) && preg_match('/^[a-z0-9_\-]{1,20}$/', $t)));
        if (!$types) {
          return null;
        }
        $in = implode(',', array_fill(0, count($types), '?'));
        $f  = $exists("fv.resource_id IN (SELECT fr.id FROM {$res} fr JOIN {$posts} fp ON fp.ID = fr.post_id WHERE fp.post_type IN ({$in}))", $c['op'] === 'not');
        return ['sql' => $f, 'binds' => $types];
      }];
      $map['author'] = ['ops' => ['is', 'not'], 'apply' => static function (array $c) use ($res, $posts, $exists, $ids) {
        $list = $ids((array) $c['value']);
        return $list ? ['sql' => $exists("fv.resource_id IN (SELECT fr.id FROM {$res} fr JOIN {$posts} fp ON fp.ID = fr.post_id WHERE fp.post_author IN (" . implode(',', $list) . '))', $c['op'] === 'not'), 'binds' => []] : null;
      }];
      $rels = $wpdb->term_relationships;
      $term = static fn () => static function (array $c) use ($res, $rels, $exists, $ids) {
        $list = $ids((array) $c['value']);
        return $list ? ['sql' => $exists("fv.resource_id IN (SELECT fr.id FROM {$res} fr JOIN {$rels} tr ON tr.object_id = fr.post_id WHERE tr.term_taxonomy_id IN (" . implode(',', $list) . '))', $c['op'] === 'not'), 'binds' => []] : null;
      };
      $map['category'] = ['ops' => ['is', 'not'], 'apply' => $term()];
      $map['tag']      = ['ops' => ['is', 'not'], 'apply' => $term()];
      $map['published'] = ['ops' => ['before', 'after', 'on'], 'apply' => static function (array $c) use ($res, $posts, $exists) {
        $day = (string) (((array) $c['value'])[0] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || !checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4))) {
          return null;
        }
        $next = gmdate('Y-m-d', strtotime($day . ' 00:00:00 UTC') + 86400);
        [$cmp, $binds] = match ((string) $c['op']) {
          'before' => ['fp.post_date < ?', [$day . ' 00:00:00']],
          'after'  => ['fp.post_date >= ?', [$next . ' 00:00:00']],
          default  => ['fp.post_date >= ? AND fp.post_date < ?', [$day . ' 00:00:00', $next . ' 00:00:00']],
        };
        return ['sql' => $exists("fv.resource_id IN (SELECT fr.id FROM {$res} fr JOIN {$posts} fp ON fp.ID = fr.post_id WHERE {$cmp})", false), 'binds' => $binds];
      }];
      $map['comments'] = ['ops' => ['gt', 'lt', 'is'], 'apply' => static function (array $c) use ($res, $posts, $exists) {
        $n = ((array) $c['value'])[0] ?? null;
        if (!is_numeric($n) || $n < 0) {
          return null;
        }
        $cmp = ['gt' => '>', 'lt' => '<'][(string) $c['op']] ?? '=';
        return ['sql' => $exists("fv.resource_id IN (SELECT fr.id FROM {$res} fr JOIN {$posts} fp ON fp.ID = fr.post_id WHERE fp.comment_count {$cmp} " . (int) $n . ')', false), 'binds' => []];
      }];
    }
    return $map;
  }

  public function options(): array {
    $types = [];
    if (function_exists('get_post_types')) {
      foreach (get_post_types(['public' => true], 'objects') as $name => $obj) {
        if ($name !== 'attachment') {
          $types[] = ['value' => (string) $name, 'label' => (string) $obj->labels->singular_name];
        }
      }
    }
    $authors = $cats = $tags = [];
    if (function_exists('get_users')) {
      foreach (get_users(['has_published_posts' => true, 'fields' => ['ID', 'display_name'], 'number' => 300, 'orderby' => 'display_name']) as $u) {
        $authors[] = ['value' => (string) $u->ID, 'label' => (string) $u->display_name];
      }
      $terms = static function (string $tax): array {
        $out = [];
        foreach ((array) get_terms(['taxonomy' => $tax, 'hide_empty' => true, 'number' => 300, 'orderby' => 'count', 'order' => 'DESC']) as $t) {
          if (is_object($t)) {
            $out[] = ['value' => (string) $t->term_taxonomy_id, 'label' => (string) $t->name, 'desc' => (string) $t->count];
          }
        }
        return $out;
      };
      $cats = $terms('category');
      $tags = $terms('post_tag');
    }
    return ['post_types' => $types, 'authors' => $authors, 'categories' => $cats, 'tags' => $tags];
  }

  public function values(string $list, string $q = '', int $limit = 50, string $ids = ''): array {
    $list  = in_array($list, self::VALUE_LISTS, true) ? $list : 'pages';
    $limit = max(1, min(100, $limit));
    $q     = trim(mb_substr($q, 0, 100));
    $like  = '%' . addcslashes($q, '%_\\') . '%';
    $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
    $flag  = $this->og->helper('analytics:flag');
    $sess  = $this->t('sessions');
    if ($list === 'pages') {
      return $this->pages($q, $limit, $ids);
    }
    if ($list === 'searches' && $ids === '') {
      return ['rows' => $this->searches($q, $limit, $since), 'total' => null];
    }
    if ($ids !== '') {
      $vals = array_slice(array_values(array_unique(array_filter(array_map('trim', explode(',', $ids)), 'strlen'))), 0, 200);
      return ['rows' => array_map(fn ($v) => $this->row($list, $v), $vals), 'total' => null];
    }
    if ($list === 'referrers') {
      $rows = $q !== ''
        ? $this->og->db->raw("SELECT r.domain AS v FROM {$this->t('referrers')} r WHERE r.domain LIKE ? GROUP BY r.domain ORDER BY MAX(r.id) DESC LIMIT {$limit}", [$like])
        : $this->og->db->raw("SELECT r.domain AS v, COUNT(*) AS n FROM {$sess} s JOIN {$this->t('referrers')} r ON r.id = s.referrer_id
            WHERE s.started_at >= ?{$flag->clean('s')} GROUP BY r.domain ORDER BY n DESC LIMIT {$limit}", [$since]);
    } elseif ($list === 'sources') {
      [$srcSql, $srcBinds] = $this->og->helper('analytics:source')->sourceSql();
      $having = $q !== '' ? ' HAVING v LIKE ?' : '';
      $rows = $this->og->db->raw("SELECT {$srcSql} AS v, COUNT(*) AS n FROM {$sess} s LEFT JOIN {$this->t('referrers')} r ON r.id = s.referrer_id
        WHERE s.started_at >= ?{$flag->clean('s')} GROUP BY v{$having} ORDER BY n DESC LIMIT {$limit}", array_merge($srcBinds, [$since], $q !== '' ? [$like] : []));
    } elseif (isset(self::JOINED[$list])) {
      [$table, $a, $c, $fk] = self::JOINED[$list];
      $col  = "{$a}.{$c}";
      $rows = $this->og->db->raw("SELECT {$col} AS v, COUNT(*) AS n FROM {$sess} s JOIN {$this->t($table)} {$a} ON {$a}.id = s.{$fk}
        WHERE s.started_at >= ? AND {$col} IS NOT NULL AND {$col} <> ''" . ($q !== '' ? " AND {$col} LIKE ?" : '') . "{$flag->clean('s')}
        GROUP BY {$col} ORDER BY n DESC LIMIT {$limit}", array_merge([$since], $q !== '' ? [$like] : []));
    } elseif ($list === 'events') {
      $rows = $this->og->db->raw("SELECT e.event_type AS v, COUNT(*) AS n FROM {$this->t('events')} e JOIN {$sess} s ON s.id = e.session_id
        WHERE s.started_at >= ?" . ($q !== '' ? ' AND e.event_type LIKE ?' : '') . "{$flag->clean('s')}
        GROUP BY e.event_type ORDER BY n DESC LIMIT {$limit}", array_merge([$since], $q !== '' ? [$like] : []));
    } elseif ($list === 'languages') {
      $lang = self::langExpr($this->t('device_profiles'), $this->t('visitors'), 's.visitor_id');
      $rows = $this->og->db->raw("SELECT {$lang} AS v, COUNT(*) AS n FROM {$sess} s WHERE s.started_at >= ?{$flag->clean('s')}
        GROUP BY v HAVING v IS NOT NULL AND v <> ''" . ($q !== '' ? ' AND v LIKE ?' : '') . " ORDER BY n DESC LIMIT {$limit}",
        array_merge([$since], $q !== '' ? [$like] : []));
    } else {
      $col  = 's.' . $list;
      $rows = $this->og->db->raw("SELECT {$col} AS v, COUNT(*) AS n FROM {$sess} s
        WHERE s.started_at >= ? AND {$col} IS NOT NULL AND {$col} <> ''" . ($q !== '' ? " AND {$col} LIKE ?" : '') . "{$flag->clean('s')}
        GROUP BY {$col} ORDER BY n DESC LIMIT {$limit}", array_merge([$since], $q !== '' ? [$like] : []));
    }
    return ['rows' => array_map(fn ($r) => $this->row($list, (string) $r['v']), $rows), 'total' => null];
  }

  private function searchTerm(string $raw): string {
    return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $raw)));
  }

  private function searchOf(string $url): string {
    $query = (string) strtok((string) substr((string) strstr($url, '?'), 1), '#');
    if ($query === '') {
      return '';
    }
    parse_str($query, $q);
    return is_string($q['s'] ?? null) ? $this->searchTerm($q['s']) : '';
  }

  private function searchIds(array $terms): array {
    $want = array_flip($terms);
    $out  = [];
    foreach ($this->og->db->raw("SELECT id, url FROM {$this->t('resources')} WHERE url LIKE ? OR url LIKE ? ORDER BY id DESC LIMIT 5000", ['%?s=%', '%&s=%']) as $r) {
      if (isset($want[$this->searchOf((string) $r['url'])])) {
        $out[] = (int) $r['id'];
      }
    }
    return $out;
  }

  private function searches(string $q, int $limit, string $since): array {
    $views = $this->t('views');
    $rows  = $this->og->db->raw("SELECT r.url, COUNT(*) AS n FROM {$views} v JOIN {$this->t('resources')} r ON r.id = v.resource_id
      WHERE v.viewed_at >= ? AND (r.url LIKE ? OR r.url LIKE ?){$this->og->helper('analytics:flag')->clean('v')}
      GROUP BY r.id ORDER BY n DESC LIMIT 2000", [$since, '%?s=%', '%&s=%']);
    $count = [];
    foreach ($rows as $r) {
      $t = $this->searchOf((string) $r['url']);
      if ($t !== '' && ($q === '' || str_contains($t, mb_strtolower($q)))) {
        $count[$t] = ($count[$t] ?? 0) + (int) $r['n'];
      }
    }
    arsort($count);
    $out = [];
    foreach (array_slice($count, 0, $limit, true) as $t => $n) {
      $out[] = ['value' => (string) $t, 'label' => (string) $t, 'desc' => (string) $n];
    }
    return $out;
  }

  public static function langExpr(string $prof, string $vis, string $visitorId): string {
    return "(SELECT LOWER(SUBSTRING_INDEX(SUBSTRING_INDEX(lp.languages, ',', 1), '-', 1)) FROM {$prof} lp
      JOIN {$vis} lv ON lv.visitor_token = lp.visitor_token WHERE lv.id = {$visitorId} LIMIT 1)";
  }

  private function row(string $list, string $v): array {
    if ($list === 'languages' && class_exists('\\Locale')) {
      $name = (string) \Locale::getDisplayLanguage($v, function_exists('get_user_locale') ? get_user_locale() : 'en');
      $name = $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1) : '';
      return ['value' => $v, 'label' => $name !== '' && $name !== $v ? $name : $v];
    }
    if ($list === 'sources') {
      if ($v === '' || $v === self::DIRECT) {
        return ['value' => self::DIRECT, 'label' => self::DIRECT];
      }
      if (str_starts_with($v, 'app:')) {
        return ['value' => $v, 'label' => substr($v, 4) . ' (app)'];
      }
    }
    return ['value' => $v, 'label' => $v];
  }

  private function pages(string $q, int $limit, string $ids): array {
    $res   = $this->t('resources');
    $total = (int) ($this->og->db->raw("SELECT COUNT(*) AS n FROM {$res}")[0]['n'] ?? 0);
    if ($ids !== '') {
      $list = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $ids)), static fn ($i) => $i > 0))), 0, 200);
      $rows = $list ? $this->og->db->raw('SELECT r.id, r.url, r.title FROM ' . $res . ' r WHERE r.id IN (' . implode(',', $list) . ')') : [];
    } elseif ($q !== '') {
      $like = '%' . addcslashes($q, '%_\\') . '%';
      $rows = $this->og->db->raw("SELECT r.id, r.url, r.title FROM {$res} r WHERE r.url LIKE ? OR r.title LIKE ? ORDER BY r.id DESC LIMIT {$limit}", [$like, $like]);
    } else {
      $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
      $rows  = $this->og->db->raw("
        SELECT r.id, r.url, r.title, COUNT(*) AS n FROM {$this->t('views')} v JOIN {$res} r ON r.id = v.resource_id
        WHERE v.viewed_at >= ?{$this->og->helper('analytics:flag')->clean('v')} GROUP BY r.id, r.url, r.title ORDER BY n DESC LIMIT {$limit}
      ", [$since]);
    }
    $out = [];
    foreach ($rows as $r) {
      $out[] = ['value' => (string) $r['id'], 'label' => $this->path((string) $r['url']) ?: (string) $r['url'], 'desc' => (string) ($r['title'] ?? '')];
    }
    return ['rows' => $out, 'total' => $total];
  }

  private function path(string $url): string {
    $p = function_exists('wp_parse_url') ? wp_parse_url($url) : parse_url($url); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- standalone fallback; under WordPress wp_parse_url() is used.
    return is_array($p) ? ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '') : '';
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

