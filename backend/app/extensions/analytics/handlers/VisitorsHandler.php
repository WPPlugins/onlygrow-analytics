<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class VisitorsHandler implements OgAware {
  use OgAwareTrait;

  public const RECENT_LIMIT = 10;
  public const RECENT_MAX   = 50;
  public const ONLINE_MAX   = 500;
  public const EXPORT_MAX   = 5000;
  public const PAGE_SIZE    = 15;
  public const RECENT_SORT = ['pages' => 's.pageviews', 'duration' => 's.duration'];
  public const RECENT_EXTRA = ['entry', 'exit', 'referrer', 'utm_campaign', 'utm_medium', 'language', 'screen', 'logged'];
  public const FREQUENCY = ['1' => [1, 1], '2' => [2, 2], '3-5' => [3, 5], '6-10' => [6, 10], '11+' => [11, PHP_INT_MAX]];

  public function recent(string $period, int $limit = self::RECENT_LIMIT, int $page = 0, string $sort = '', string $dir = 'desc',
                         string $columns = '', bool $export = false): array {
    $want   = array_values(array_intersect(self::RECENT_EXTRA, array_map('trim', explode(',', $columns))));
    $w      = $this->og->handler('analytics:stats')->window($period);
    $limit  = max(1, min($export ? self::EXPORT_MAX : self::RECENT_MAX, $limit));
    $paged  = $page > 0;
    $total  = $paged ? $this->visits($w) : 0;
    $last   = $paged ? max(1, (int) ceil($total / $limit)) : 1;
    $page   = $paged ? min($page, $last) : 1;
    $offset = ($page - 1) * $limit;
    $by   = isset(self::RECENT_SORT[$sort]) ? self::RECENT_SORT[$sort] . ($dir === 'asc' ? ' ASC' : ' DESC') . ', ' : '';
    $rows = $this->select('s.started_at >= ? AND s.started_at < ?', [$w['from'], $w['to']],
      "ORDER BY {$by}s.started_at DESC, s.id DESC LIMIT {$limit} OFFSET {$offset}", false, $want);
    $out = $this->extras(array_map(fn (array $r) => $this->row($r), $rows), $rows, $want);
    $res = ['period' => $w['period'], 'rows' => $out];
    return $paged ? $res + ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => $last] : $res;
  }

  public function online(int $limit = self::ONLINE_MAX): array {
    $limit  = max(1, min(self::ONLINE_MAX, $limit));
    $this->og->load('handler', 'analytics:segment');
    $cutoff = $this->og->date->toMysql('@' . (time() - max(1, (int) $this->og->helper('analytics:settings')->get('online_seconds', 30))));
    $rows   = $this->select('s.last_seen_at >= ?', [$cutoff], "ORDER BY s.last_seen_at DESC, s.id DESC LIMIT {$limit}", true);
    $res    = [];
    if ($ids = array_filter(array_map(static fn ($r) => (int) ($r['page_id'] ?? 0), $rows))) {
      $in = implode(',', array_fill(0, count($ids), '?'));
      foreach ($this->og->db->raw("SELECT id, url, title FROM {$this->t('resources')} WHERE id IN ({$in})", array_values($ids)) as $p) {
        $res[(int) $p['id']] = $p;
      }
    }
    return array_map(function (array $r) use ($res) {
      $p    = $res[(int) ($r['page_id'] ?? 0)] ?? null;
      $path = $p ? ((string) strtok((string) preg_replace('~^[a-z][a-z0-9+.-]*://[^/?#]*~i', '', (string) $p['url']), '?#') ?: '/') : '';
      return $this->row($r) + ['page' => $path, 'page_title' => $p ? (string) ($p['title'] ?? '') : '', 'page_url' => $p ? (string) $p['url'] : ''];
    }, $rows);
  }

  public function ofVisitor(int $visitorId, int $limit, int $only = 0): array {
    $want  = ['entry', 'exit', 'referrer', 'language', 'screen', 'logged'];
    $this->og->load('handler', 'analytics:segment');
    $where = 's.visitor_id = ?' . ($only > 0 ? ' AND s.id = ?' : '');
    $rows  = $this->select($where, $only > 0 ? [$visitorId, $only] : [$visitorId],
      'ORDER BY s.started_at DESC, s.id DESC LIMIT ' . max(1, $limit), false, $want);
    return $this->extras(array_map(fn (array $r) => $this->row($r), $rows), $rows, $want);
  }

  private function select(string $where, array $params, string $tail, bool $page = false, array $want = []): array {
    [$srcSql, $srcParams] = $this->og->helper('analytics:source')->sourceSql();
    $last    = "(SELECT vw.resource_id FROM {$this->t('views')} vw WHERE vw.session_id = s.id ORDER BY vw.viewed_at DESC, vw.id DESC LIMIT 1)";
    $pageSql = $page ? ", {$last} AS page_id" : '';
    $prof    = $this->t('device_profiles');
    $extra   = [
      'entry'        => ', s.landing_resource_id AS entry_id',
      'exit'         => ", {$last} AS exit_id",
      'referrer'     => ', r.domain AS referrer',
      'utm_campaign' => ', s.utm_campaign',
      'utm_medium'   => ', s.utm_medium',
      'language'     => ', ' . SegmentHandler::langExpr($prof, $this->t('visitors'), 's.visitor_id') . ' AS language',
      'screen'       => ", (SELECT fp.screen_width FROM {$prof} fp WHERE fp.visitor_token = v.visitor_token LIMIT 1) AS screen",
      'logged'       => ', s.wp_user_id',
    ];
    $pageSql .= implode('', array_intersect_key($extra, array_flip($want)));
    return $this->og->db->raw("
      SELECT s.id, s.started_at, s.pageviews, s.duration, s.is_bounce, s.last_seen_at, v.first_seen_at,
        -- Qué visita es de esa persona (1 = la primera), por idx_visitor_started; del detalle: tras 180 días, cuenta desde ahí.
        (SELECT COUNT(*) FROM {$this->t('sessions')} x WHERE x.visitor_id = s.visitor_id AND x.started_at <= s.started_at) AS visit_n,
        g.country_code, g.region, g.city, d.device_type, d.brand, d.model, d.browser, d.os, {$srcSql} AS source{$pageSql}
      FROM {$this->t('sessions')} s
        JOIN {$this->t('visitors')} v ON v.id = s.visitor_id
        LEFT JOIN {$this->t('referrers')} r ON r.id = s.referrer_id
        LEFT JOIN {$this->t('geolocations')} g ON g.id = s.geo_id
        LEFT JOIN {$this->t('devices')} d ON d.id = s.device_id
      WHERE {$where}{$this->clean('s')}
      {$tail}
    ", array_merge($srcParams, $params));
  }

  private function extras(array $out, array $rows, array $want): array {
    if (!$want) {
      return $out;
    }
    $ids = [];
    foreach ($rows as $r) {
      foreach (['entry_id', 'exit_id'] as $k) {
        if (!empty($r[$k])) {
          $ids[(int) $r[$k]] = true;
        }
      }
    }
    $pages = [];
    if ($ids) {
      $in = implode(',', array_fill(0, count($ids), '?'));
      foreach ($this->og->db->raw("SELECT id, url, title FROM {$this->t('resources')} WHERE id IN ({$in})", array_keys($ids)) as $p) {
        $pages[(int) $p['id']] = ['path' => (string) strtok((string) preg_replace('~^[a-z][a-z0-9+.-]*://[^/?#]*~i', '', (string) $p['url']), '?#') ?: '/',
                                  'title' => (string) ($p['title'] ?? '')];
      }
    }
    foreach ($out as $i => $row) {
      $r = $rows[$i];
      foreach ($want as $k) {
        $row[$k] = match ($k) {
          'entry'  => $pages[(int) ($r['entry_id'] ?? 0)] ?? null,
          'exit'   => $pages[(int) ($r['exit_id'] ?? 0)] ?? null,
          'screen' => isset($r['screen']) ? (int) $r['screen'] : null,
          'logged' => !empty($r['wp_user_id']),
          default  => (string) ($r[$k] ?? ''),
        };
      }
      $out[$i] = $row;
    }
    return $out;
  }

  private function row(array $r): array {
    $device = $this->og->helper('analytics:device');
    $source = $this->og->helper('analytics:source');
    $img    = 'public/app/extensions/analytics/assets/img/';
    $zone   = $this->og->helper('analytics:time')->viewZone();
    $utc    = new \DateTimeZone('UTC');
    $browser = (string) ($r['browser'] ?: 'Unknown');
    $os      = (string) ($r['os'] ?: 'Unknown');
    $src     = (string) $r['source'];
    $started = new \DateTimeImmutable((string) $r['started_at'], $utc);
    return [
      'id'       => (int) $r['id'],
      'at'       => $started->setTimezone($zone)->format('Y-m-d H:i:s'),
      'new'      => abs(strtotime((string) $r['first_seen_at'] . ' UTC') - $started->getTimestamp()) <= 5,
      'visit_n'  => max(1, (int) $r['visit_n']),
      'cc'       => strtolower((string) ($r['country_code'] ?? '')),
      'city'     => (string) ($r['city'] ?? ''),
      'region'   => (string) ($r['region'] ?? ''),
      'type'     => (string) ($r['device_type'] ?: 'Unknown'),
      'brand'    => (string) ($r['brand'] ?? ''),
      'model'    => (string) ($r['model'] ?? ''),
      'browser'  => $browser,
      'browser_icon' => $browser !== 'Unknown' ? $device->icon($this->og->dir($img . 'browsers'), $browser) : [null, false],
      'os'       => $os,
      'os_icon'  => $os !== 'Unknown' ? $device->icon($this->og->dir($img . 'os'), $os) : [null, false],
      'source'   => $src,
      'source_icon' => $source->icon($src),
      'source_mono' => in_array($source->icon($src), $source::MONO, true),
      'source_favicon' => $source->icon($src) === null && str_contains($src, '.') && !$source->isApp($src) ? $this->og->handler('analytics:favicon')->url($src) : null,
      'app'      => $source->isApp($src),
      'pages'    => (int) $r['pageviews'],
      'duration' => (int) $r['duration'],
      'bounce'   => (bool) $r['is_bounce'],
    ];
  }

  public function top(string $period, int $limit = self::RECENT_LIMIT, int $page = 0): array {
    $w      = $this->og->handler('analytics:stats')->window($period);
    $limit  = max(1, min(self::RECENT_MAX, $limit));
    $sess   = $this->t('sessions');
    $sum    = $this->og->db->raw("SELECT COUNT(DISTINCT s.visitor_id) AS people, COALESCE(SUM(s.pageviews), 0) AS views
      FROM {$sess} s WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}", [$w['from'], $w['to']])[0] ?? [];
    $found  = (int) ($sum['people'] ?? 0);
    $last   = max(1, (int) ceil($found / $limit));
    $page   = $page > 0 ? min($page, $last) : 0;
    $offset = $page > 0 ? ($page - 1) * $limit : 0;
    $rows   = $this->og->db->raw("
      SELECT s.visitor_id, COUNT(*) AS visits, SUM(s.pageviews) AS views, MAX(s.id) AS sid
      FROM {$sess} s WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}
      GROUP BY s.visitor_id ORDER BY views DESC, visits DESC, sid DESC LIMIT {$limit} OFFSET {$offset}
    ", [$w['from'], $w['to']]);
    $info = [];
    if ($sids = array_map(static fn ($r) => (int) $r['sid'], $rows)) {
      $in = implode(',', array_fill(0, count($sids), '?'));
      foreach ($this->og->db->raw("
        SELECT s.id, g.country_code, g.city, d.browser, d.os, d.device_type
        FROM {$sess} s LEFT JOIN {$this->t('geolocations')} g ON g.id = s.geo_id LEFT JOIN {$this->t('devices')} d ON d.id = s.device_id
        WHERE s.id IN ({$in})", $sids) as $r) {
        $info[(int) $r['id']] = $r;
      }
    }
    $out = [];
    foreach ($rows as $r) {
      $i = $info[(int) $r['sid']] ?? [];
      $out[] = [
        'key'     => (string) $r['visitor_id'],
        'n'       => (int) $r['views'],
        'visits'  => (int) $r['visits'],
        'cc'      => strtolower((string) ($i['country_code'] ?? '')),
        'city'    => (string) ($i['city'] ?? ''),
        'browser' => (string) (($i['browser'] ?? '') ?: 'Unknown'),
        'os'      => (string) (($i['os'] ?? '') ?: 'Unknown'),
        'type'    => (string) (($i['device_type'] ?? '') ?: 'Unknown'),
      ];
    }
    $res = ['period' => $w['period'], 'list' => 'top', 'total' => (int) ($sum['views'] ?? 0), 'rows' => $out];
    return $page > 0 ? ['visits' => $res['total'], 'total' => $found, 'per_page' => $limit, 'current_page' => $page, 'last_page' => $last] + $res : $res;
  }

  public function languages(string $period, int $limit = 10): array {
    $w     = $this->og->handler('analytics:stats')->window($period);
    $limit = max(1, min(100, $limit));
    $rows = $this->og->db->raw("
      SELECT LOWER(SUBSTRING_INDEX(SUBSTRING_INDEX(COALESCE(p.languages, ''), ',', 1), '-', 1)) AS k, COUNT(*) AS n
      FROM {$this->t('sessions')} s
        JOIN {$this->t('visitors')} v ON v.id = s.visitor_id
        LEFT JOIN {$this->t('device_profiles')} p ON p.visitor_token = v.visitor_token
      WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}
      GROUP BY k ORDER BY n DESC LIMIT {$limit}
    ", [$w['from'], $w['to']]);
    $out = [];
    foreach ($rows as $r) {
      $out[] = ['key' => trim((string) $r['k']) !== '' ? (string) $r['k'] : 'unknown', 'n' => (int) $r['n']];
    }
    return ['period' => $w['period'], 'list' => 'languages', 'total' => $this->visits($w), 'rows' => $out];
  }

  public function frequency(string $period): array {
    $w    = $this->og->handler('analytics:stats')->window($period);
    $case = [];
    foreach (self::FREQUENCY as $key => [$lo, $hi]) {
      $case[] = $hi === PHP_INT_MAX ? "WHEN n >= {$lo} THEN '{$key}'" : "WHEN n BETWEEN {$lo} AND {$hi} THEN '{$key}'";
    }
    $rows = $this->og->db->raw("
      SELECT CASE " . implode(' ', $case) . " END AS k, COUNT(*) AS n FROM (
        SELECT s.visitor_id, COUNT(*) AS n FROM {$this->t('sessions')} s
        WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')} GROUP BY s.visitor_id
      ) f GROUP BY k
    ", [$w['from'], $w['to']]);
    $count = array_column($rows, 'n', 'k');
    $out   = [];
    $total = 0;
    foreach (array_keys(self::FREQUENCY) as $key) {
      $n = (int) ($count[$key] ?? 0);
      $total += $n;
      $out[] = ['key' => (string) $key, 'n' => $n];
    }
    return ['period' => $w['period'], 'list' => 'frequency', 'total' => $total, 'rows' => $out];
  }

  private function visits(array $w): int {
    return (int) ($this->og->db->raw(
      "SELECT COUNT(*) AS n FROM {$this->t('sessions')} s WHERE s.started_at >= ? AND s.started_at < ?{$this->clean('s')}",
      [$w['from'], $w['to']]
    )[0]['n'] ?? 0);
  }

  private function clean(string $alias = ''): string {
    return $this->og->helper('analytics:flag')->clean($alias) . $this->og->handler('analytics:segment')->on('sessions', $alias);
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

