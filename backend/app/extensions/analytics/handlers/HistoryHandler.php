<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;
use OnlygrowAnalytics\App\Analytics\Handlers\History\Source;

final class HistoryHandler implements OgAware {
  use OgAwareTrait;

  public const KEY    = 'history';
  private const CHUNK  = 31;
  private const BUDGET = 15;
  private const SOURCES = [
    'wp-statistics'         => 'WpStatisticsSource',
    'independent-analytics' => 'IndependentAnalyticsSource',
    'burst-statistics'      => 'BurstSource',
    'koko-analytics'        => 'KokoSource',
    'statify'               => 'StatifySource',
    'wp-slimstat'           => 'SlimStatSource',
    'matomo'                => 'MatomoSource',
    'visitors-traffic-real-time-statistics' => 'VisitorTrafficSource',
    'wp-stats-manager'      => 'WpVisitorStatisticsSource',
    'post-views-counter'    => 'PostViewsCounterSource',
  ];

  private array $made = [];

  public function found(): ?array {
    $start = $this->ourStart();
    $done  = (array) $this->og->helper('analytics:state')->get(self::KEY, []);
    foreach (array_keys(self::SOURCES) as $slug) {
      if (!empty($done[$slug]['days'])) {
        continue;
      }
      $src = $this->source($slug);
      if ($src->available() && ($range = $src->range()) && $range['from'] <= $this->until($range['to'], $start)) {
        return ['slug' => $slug, 'name' => $src->name(), 'from' => $range['from']];
      }
    }
    return null;
  }

  public function list(): array {
    $start = $this->ourStart();
    $done  = (array) $this->og->helper('analytics:state')->get(self::KEY, []);
    $out   = [];
    foreach (array_keys(self::SOURCES) as $slug) {
      $src = $this->source($slug);
      if (!$src->available() || !($range = $src->range())) {
        continue;
      }
      $to   = $this->until($range['to'], $start);
      $days = $to !== null && $to >= $range['from'] ? $this->count($range['from'], $to) : 0;
      $have = $days > 0 ? (int) ($this->og->db->raw("SELECT COUNT(DISTINCT date) AS n FROM {$this->t('daily_totals')} WHERE date >= ? AND date <= ?", [$range['from'], $to])[0]['n'] ?? 0) : 0;
      $out[] = [
        'slug' => $slug, 'name' => $src->name(), 'from' => $range['from'], 'to' => $range['to'],
        'import_to' => $to, 'days' => $days,
        'pending' => ($done[$slug]['checked_to'] ?? '') >= (string) $to ? 0 : max(0, $days - $have),
        'imported' => !empty($done[$slug]['days']) ? ['days' => (int) ($done[$slug]['days'] ?? 0), 'at' => (int) ($done[$slug]['at'] ?? 0)] : null,
      ];
    }
    return ['our_start' => $start, 'sources' => $out];
  }

  public function run(string $slug, ?string $cursor = null): array {
    $src = $this->source($slug);
    if (!$src->available() || !($range = $src->range())) {
      return ['status' => 'empty'];
    }
    $to = $this->until($range['to'], $this->ourStart());
    if ($to === null || $to < $range['from']) {
      return ['status' => 'nothing', 'next' => null, 'written' => 0];
    }
    $day   = $cursor && preg_match('/^\d{4}-\d{2}-\d{2}$/', $cursor) && $cursor > $range['from'] ? $cursor : $range['from'];
    $time  = $this->og->helper('analytics:time');
    $limit = microtime(true) + self::BUDGET;
    $wrote = [];
    for ($n = 0; $day <= $to && $n < self::CHUNK && microtime(true) < $limit; $n++) {
      if (!$this->hasDay($day)) {
        [$from, $until] = $time->dayBounds($day);
        $data = $src->day($day, $from, $until);
        if ($this->write($day, $data)) {
          $wrote[] = $day;
        }
      }
      $day = $this->next($day);
    }
    $this->remember($slug, $wrote, $day > $to ? $to : null);
    $total = $this->count($range['from'], $to);
    return ['status' => 'ok', 'next' => $day <= $to ? $day : null, 'written' => count($wrote),
      'done' => min($total, $this->count($range['from'], $day) - 1), 'total' => $total];
  }

  public function undo(string $slug): array {
    $state = $this->og->helper('analytics:state');
    $all   = (array) $state->get(self::KEY, []);
    $runs  = (array) ($all[$slug]['runs'] ?? []);
    $days  = 0;
    foreach ($runs as [$from, $to]) {
      foreach (['daily_totals', 'daily_pages', 'daily_sources', 'daily_devices', 'daily_geo'] as $table) {
        $this->og->db->raw("DELETE FROM {$this->t($table)} WHERE date >= ? AND date <= ?", [$from, $to]);
      }
      $days += $this->count($from, $to);
    }
    unset($all[$slug]);
    $state->set(self::KEY, $all);
    return ['status' => 'ok', 'days' => $days];
  }

  private function ourStart(): string {
    $zone = $this->og->helper('analytics:time')->dayZone();
    $at   = $this->og->helper('analytics:journey')->installedAt();
    $day  = (new \DateTimeImmutable($at, new \DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');
    $first = $this->og->db->raw("SELECT MIN(viewed_at) AS d FROM {$this->t('views')}")[0]['d'] ?? null;
    if ($first) {
      $fd  = (new \DateTimeImmutable($first, new \DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');
      $day = min($day, $fd);
    }
    return $day;
  }

  private function until(string $sourceTo, string $ourStart): ?string {
    $before = (new \DateTimeImmutable($ourStart))->modify('-1 day')->format('Y-m-d');
    return min($sourceTo, $before);
  }

  private function hasDay(string $day): bool {
    return (bool) $this->og->db->raw("SELECT 1 AS x FROM {$this->t('daily_totals')} WHERE date = ? LIMIT 1", [$day]);
  }

  private function write(string $day, array $d): bool {
    $tot = $d['totals'] ?? [];
    if ((int) ($tot['views'] ?? 0) <= 0 && (int) ($tot['visitors'] ?? 0) <= 0) {
      return false;
    }
    $now      = $this->og->date->toMysql();
    $views    = (int) $tot['views'];
    $visitors = (int) $tot['visitors'];
    $visits   = max((int) ($tot['visits'] ?? 0), $visitors > 0 ? 1 : 0);
    $this->og->db->raw("INSERT INTO {$this->t('daily_totals')} (date, flag, views, visits, visitors, new_visitors, bounces, duration, actions, max_actions, created_at)
      VALUES (?, 0, ?, ?, ?, 0, 0, 0, ?, 0, ?)", [$day, $views, $visits, $visitors, $views, $now]);
    $this->pages($day, (array) ($d['pages'] ?? []));
    $this->sources($day, (array) ($d['refs'] ?? []), $visits, $views);
    $this->devices($day, (array) ($d['devices'] ?? []));
    $this->geo($day, (array) ($d['geo'] ?? []));
    return true;
  }

  private function pages(string $day, array $rows): void {
    $res = $this->og->handler('analytics:resource');
    $sum = [];
    foreach ($rows as $r) {
      $url = trim((string) ($r['url'] ?? ''));
      if ($url === '' || (int) ($r['views'] ?? 0) <= 0) {
        continue;
      }
      $id = $res->resource($res->normalizeUrl($this->slash($url)), isset($r['title']) ? (string) $r['title'] : null);
      $sum[$id]['views']  = ($sum[$id]['views'] ?? 0) + (int) $r['views'];
      $sum[$id]['visits'] = ($sum[$id]['visits'] ?? 0) + (int) ($r['visits'] ?? 0);
    }
    foreach ($sum as $id => $s) {
      $this->og->db->raw("INSERT INTO {$this->t('daily_pages')} (date, flag, resource_id, views, visits, entries, exits, bounces, entry_views, entry_duration, not_found, duration)
        VALUES (?, 0, ?, ?, ?, 0, 0, 0, 0, 0, 0, 0) ON DUPLICATE KEY UPDATE views = views + VALUES(views), visits = visits + VALUES(visits)",
        [$day, $id, $s['views'], max($s['visits'], 1)]);
    }
  }

  private function sources(string $day, array $rows, int $visits, int $views): void {
    $url  = $this->og->url;
    $list = [];
    $sumV = 0;
    foreach ($rows as $r) {
      $u = trim((string) ($r['url'] ?? ''));
      $v = max(0, (int) ($r['visits'] ?? 0));
      if ($v === 0) {
        continue;
      }
      $list[] = [$u === '' ? '' : (string) $url->domain($u), mb_substr($u, 0, 2000), $v, max(0, (int) ($r['views'] ?? 0))];
      $sumV += $v;
    }
    if ($sumV < $visits) {
      $list[] = ['', '', $visits - $sumV, max(0, $views - array_sum(array_column($list, 3)))];
    }
    if (!$list) {
      return;
    }
    $sel = [];
    $binds = [];
    foreach ($list as $i => [$domain, $full, $v, $vw]) {
      $sel[] = 'SELECT ? AS rid, ? AS domain, ? AS full_url, ? AS visits, ? AS views';
      array_push($binds, $i, $domain, $full, $v, $vw);
    }
    $derived = '(' . implode(' UNION ALL ', $sel) . ')';
    $helper = $this->og->helper('analytics:source');
    [$ch, $chParams]   = $helper->channelSql();
    [$src, $srcParams] = $helper->sourceSql();
    $ds = $this->t('daily_sources');
    $this->og->db->raw("
      INSERT INTO {$ds} (date, flag, channel, source, visits, views, bounces, duration)
      SELECT ?, 0, LEFT({$ch}, 40) AS ch, LEFT(COALESCE({$src}, ''), 190) AS src, SUM(r.visits), SUM(r.views), 0, 0
      FROM {$derived} r
      JOIN (SELECT rid, NULL AS utm_source, NULL AS utm_medium, NULL AS entry_params, CASE WHEN domain = '' THEN NULL ELSE 1 END AS referrer_id FROM {$derived} q) s ON s.rid = r.rid
      GROUP BY ch, src
      ON DUPLICATE KEY UPDATE {$ds}.visits = {$ds}.visits + VALUES(visits), {$ds}.views = {$ds}.views + VALUES(views)
    ", array_merge([$day], $chParams, $srcParams, $binds, $binds));
  }

  private function devices(string $day, array $rows): void {
    $sum = [];
    foreach ($rows as $r) {
      $k = ($r['type'] ?? 'Unknown') . "\0" . ($r['browser'] ?? 'Unknown') . "\0" . ($r['os'] ?? 'Unknown');
      $sum[$k]['visits'] = ($sum[$k]['visits'] ?? 0) + (int) ($r['visits'] ?? 0);
      $sum[$k]['views']  = ($sum[$k]['views'] ?? 0) + (int) ($r['views'] ?? 0);
    }
    foreach ($sum as $k => $s) {
      [$type, $browser, $os] = explode("\0", $k);
      $this->og->db->raw("INSERT INTO {$this->t('daily_devices')} (date, flag, device_type, browser, os, visits, views, bounces, duration)
        VALUES (?, 0, ?, ?, ?, ?, ?, 0, 0) ON DUPLICATE KEY UPDATE visits = visits + VALUES(visits), views = views + VALUES(views)",
        [$day, $type, $browser, $os, $s['visits'], $s['views']]);
    }
  }

  private function geo(string $day, array $rows): void {
    $sum = [];
    foreach ($rows as $r) {
      $cc = preg_match('/^[A-Z]{2}$/', (string) ($r['cc'] ?? '')) && !in_array($r['cc'], ['XX', 'ZZ', 'EU', 'AP'], true) ? (string) $r['cc'] : '';
      $k  = $cc . "\0" . mb_substr((string) ($r['region'] ?? ''), 0, 100) . "\0" . mb_substr((string) ($r['city'] ?? ''), 0, 100);
      $sum[$k]['visits'] = ($sum[$k]['visits'] ?? 0) + (int) ($r['visits'] ?? 0);
      $sum[$k]['views']  = ($sum[$k]['views'] ?? 0) + (int) ($r['views'] ?? 0);
    }
    foreach ($sum as $k => $s) {
      [$cc, $region, $city] = explode("\0", $k);
      $this->og->db->raw("INSERT INTO {$this->t('daily_geo')} (date, flag, country_code, region, city, device_type, visits, views, bounces, duration)
        VALUES (?, 0, ?, ?, ?, '', ?, ?, 0, 0) ON DUPLICATE KEY UPDATE visits = visits + VALUES(visits), views = views + VALUES(views)",
        [$day, $cc, $region, $city, $s['visits'], $s['views']]);
    }
  }

  private function remember(string $slug, array $wrote, ?string $checkedTo = null): void {
    if (!$wrote && $checkedTo === null) {
      return;
    }
    $state = $this->og->helper('analytics:state');
    $all   = (array) $state->get(self::KEY, []);
    $runs  = (array) ($all[$slug]['runs'] ?? []);
    foreach ($wrote as $day) {
      $last = count($runs) - 1;
      if ($last >= 0 && $this->next($runs[$last][1]) === $day) {
        $runs[$last][1] = $day;
      } else {
        $runs[] = [$day, $day];
      }
    }
    $all[$slug] = ['runs' => $runs, 'days' => (int) ($all[$slug]['days'] ?? 0) + count($wrote), 'at' => time(),
      'checked_to' => $checkedTo ?? ($all[$slug]['checked_to'] ?? null)];
    $state->set(self::KEY, $all);
  }

  private function source(string $slug): Source {
    if (!isset(self::SOURCES[$slug])) {
      throw new \InvalidArgumentException("history: origen desconocido '{$slug}'"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- developer error, the route answers 422 before reaching it.
    }
    if (!isset($this->made[$slug])) {
      require_once $this->og->appDir('extensions/analytics/handlers/History/Source.php');
      require_once $this->og->appDir('extensions/analytics/handlers/History/' . self::SOURCES[$slug] . '.php');
      $class = 'OnlygrowAnalytics\\App\\Analytics\\Handlers\\History\\' . self::SOURCES[$slug];
      $this->made[$slug] = new $class($this->og);
    }
    return $this->made[$slug];
  }

  public static function isSource(string $slug): bool {
    return isset(self::SOURCES[$slug]);
  }

  private function t(string $name): string {
    return $this->og->db->prefixFor('app') . $name;
  }

  private function slash(string $url): string {
    static $ends = null;
    $ends ??= function_exists('get_option') && str_ends_with((string) get_option('permalink_structure'), '/');
    $parts = function_exists('wp_parse_url') ? (array) wp_parse_url($url) : [];
    $path  = (string) ($parts['path'] ?? '');
    if (!$ends || $path === '' || str_ends_with($path, '/') || isset($parts['query']) || str_contains(basename($path), '.')) {
      return $url;
    }
    return preg_replace('#' . preg_quote($path, '#') . '(?=(\#.*)?$)#', $path . '/', $url, 1) ?? $url;
  }

  private function next(string $day): string {
    return (new \DateTimeImmutable($day))->modify('+1 day')->format('Y-m-d');
  }

  private function count(string $from, string $to): int {
    return (int) (new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days + 1;
  }
}

