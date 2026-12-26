<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class VisitorProfileHandler implements OgAware {
  use OgAwareTrait;

  public const VISITS = 15;
  public const VIEWS  = 100;

  public function run(int $sessionId): ?array {
    $p     = $this->og->db->prefixFor('app');
    $s     = $this->og->db->raw("SELECT s.id, s.visitor_id, s.wp_user_id, v.visitor_token, v.first_seen_at FROM {$p}sessions s
      JOIN {$p}visitors v ON v.id = s.visitor_id WHERE s.id = ?{$this->clean('s')}", [$sessionId])[0] ?? null;
    if (!$s) {
      return null;
    }
    $vid    = (int) $s['visitor_id'];
    $tot    = $this->og->db->raw("SELECT COUNT(*) AS visits, COALESCE(SUM(s.pageviews), 0) AS views FROM {$p}sessions s
      WHERE s.visitor_id = ?{$this->clean('s')}", [$vid])[0] ?? [];
    $people = $this->og->handler('analytics:visitors');
    $visits = $people->ofVisitor($vid, self::VISITS);
    if (!in_array($sessionId, array_column($visits, 'id'), true)) {
      $visits = array_merge($visits, $people->ofVisitor($vid, 1, $sessionId));
    }
    $items = $this->views(array_column($visits, 'id'));
    $zone  = $this->og->helper('analytics:time')->viewZone();
    if (function_exists('apply_filters')) {
      $items = (array) apply_filters('onlygrow_analytics_visitor_items', $items, array_column($visits, 'id'), $vid, (string) $s['visitor_token'], $this->bounds(array_column($visits, 'id')));
      $utc   = new \DateTimeZone('UTC');
      foreach ($items as $sid => $list) {
        foreach ((array) $list as $k => $it) {
          if (is_array($it) && empty($it['at']) && !empty($it['at_utc'])) {
            $items[$sid][$k]['at'] = (new \DateTimeImmutable((string) $it['at_utc'], $utc))->setTimezone($zone)->format('Y-m-d H:i:s');
          }
        }
      }
    }
    foreach ($visits as $i => $v) {
      $list = array_values((array) ($items[$v['id']] ?? []));
      usort($list, static fn ($a, $b) => strcmp((string) ($a['at'] ?? ''), (string) ($b['at'] ?? '')));
      $visits[$i]['items'] = $list;
    }
    $ips = [];
    if (function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev()) {
      $ips = array_values(array_filter(array_column($this->og->db->raw("SELECT DISTINCT s.ip FROM {$p}sessions s
        WHERE s.visitor_id = ? AND s.ip IS NOT NULL AND s.ip <> ''{$this->clean('s')}", [$vid]), 'ip')));
    }
    $user = (int) $s['wp_user_id'] > 0 && Og::isWordPress() ? get_userdata((int) $s['wp_user_id']) : null;
    return [
      'visitor' => [
        'hash'       => '#' . substr(md5((string) $s['visitor_token']), 0, 8),
        'first_seen' => (new \DateTimeImmutable((string) $s['first_seen_at'], new \DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d H:i:s'),
        'visits'     => (int) ($tot['visits'] ?? 0),
        'views'      => (int) ($tot['views'] ?? 0),
        'user'       => $user ? (string) $user->display_name : null,
        'ips'        => $ips,
        'anonymized' => (bool) $this->og->helper('analytics:settings')->get('anonymize_ip'),
      ],
      'current' => $sessionId,
      'connectors' => Og::isWordPress() ? in_array('onlygrow-connections/onlygrow-connections.php', (array) get_option('active_plugins', []), true) : null,
      'visits'  => $visits,
      'more'    => max(0, (int) ($tot['visits'] ?? 0) - count($visits)),
    ];
  }

  private function bounds(array $ids): array {
    if (!$ids) {
      return [];
    }
    $p   = $this->og->db->prefixFor('app');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $out = [];
    foreach ($this->og->db->raw("SELECT s.id, s.started_at, COALESCE(s.last_seen_at, s.ended_at, s.started_at) AS ended FROM {$p}sessions s
      WHERE s.id IN ({$in}){$this->clean('s')}", $ids) as $r) {
      $out[(int) $r['id']] = [(string) $r['started_at'], (string) $r['ended']];
    }
    return $out;
  }

  private function clean(string $alias): string {
    return $this->og->helper('analytics:flag')->clean($alias);
  }

  private function views(array $ids): array {
    if (!$ids) {
      return [];
    }
    $p    = $this->og->db->prefixFor('app');
    $in   = implode(',', array_fill(0, count($ids), '?'));
    $zone = $this->og->helper('analytics:time')->viewZone();
    $utc  = new \DateTimeZone('UTC');
    $rows = $this->og->db->raw("SELECT v.session_id, v.viewed_at, v.page_status, r.url, r.title FROM {$p}views v
      JOIN {$p}resources r ON r.id = v.resource_id
      WHERE v.session_id IN ({$in}){$this->clean('v')} ORDER BY v.viewed_at, v.id", $ids);
    $out = [];
    foreach ($rows as $r) {
      $sid = (int) $r['session_id'];
      if (count($out[$sid] ?? []) >= self::VIEWS) {
        continue;
      }
      $url = (string) $r['url'];
      $out[$sid][] = [
        'type'   => 'view',
        'at'     => (new \DateTimeImmutable((string) $r['viewed_at'], $utc))->setTimezone($zone)->format('Y-m-d H:i:s'),
        'title'  => (string) ($r['title'] ?? ''),
        'path'   => (string) strtok((string) preg_replace('~^[a-z][a-z0-9+.-]*://[^/?#]*~i', '', $url), '?#') ?: '/',
        'url'    => $url,
        'status' => (int) $r['page_status'],
      ];
    }
    return $out;
  }
}

