<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class TouchesHandler implements OgAware {
  use OgAwareTrait;

  public const MAX = 200;

  public function sessions(string $token, string $untilUtc, int $days): array {
    if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/', $token) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $untilUtc)) {
      return [];
    }
    $p    = $this->og->db->prefixFor('app');
    $flag = $this->og->helper('analytics:flag');
    $vid  = (int) ($this->og->db->raw("SELECT v.id FROM {$p}visitors v WHERE v.visitor_token = ?{$flag->clean('v')}", [$token])[0]['id'] ?? 0);
    if (!$vid) {
      return [];
    }
    $from = gmdate('Y-m-d H:i:s', (int) strtotime($untilUtc . ' UTC') - max(1, min(548, $days)) * 86400);
    $help = $this->og->helper('analytics:source');
    [$srcSql, $srcP] = $help->sourceSql();
    [$chSql, $chP]   = $help->channelSql();
    $rows = $this->og->db->raw("SELECT s.started_at, s.utm_source, s.utm_medium, s.utm_campaign, s.utm_content, s.utm_term, s.entry_params,
        s.pageviews, r.full_url AS ref_url, r.domain AS ref_domain, res.url AS landing, {$srcSql} AS src_name, {$chSql} AS channel
      FROM {$p}sessions s
      LEFT JOIN {$p}referrers r ON r.id = s.referrer_id
      LEFT JOIN {$p}resources res ON res.id = s.landing_resource_id
      WHERE s.visitor_id = ? AND s.started_at >= ? AND s.started_at <= ?{$flag->clean('s')}
      ORDER BY s.started_at DESC LIMIT " . self::MAX, array_merge($srcP, $chP, [$vid, $from, $untilUtc]));
    $out = [];
    foreach (array_reverse($rows) as $r) {
      $params = json_decode((string) ($r['entry_params'] ?? ''), true);
      $out[] = [
        'at' => (string) $r['started_at'], 'source' => (string) ($r['utm_source'] ?? ''), 'medium' => (string) ($r['utm_medium'] ?? ''),
        'campaign' => (string) ($r['utm_campaign'] ?? ''), 'content' => (string) ($r['utm_content'] ?? ''), 'term' => (string) ($r['utm_term'] ?? ''),
        'params' => is_array($params) ? $params : [], 'referrer' => (string) ($r['ref_url'] ?: ($r['ref_domain'] ?? '')),
        'landing' => (string) ($r['landing'] ?? ''), 'pages' => (int) $r['pageviews'],
        'name' => $help->isApp((string) $r['src_name']) ? substr((string) $r['src_name'], strlen($help::APP_PREFIX)) . ' (app)' : (string) $r['src_name'],
        'channel' => (string) ($r['channel'] ?? ''),
      ];
    }
    return $out;
  }
}

