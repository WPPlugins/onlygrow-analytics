<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class SessionHandler implements OgAware {
  use OgAwareTrait;

  private const UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
  private const RETURN_WINDOW = 86400;

  private array $visitorIds = [];
  private array $visitorSeen = [];
  private array $sessionRows = [];
  private array $sessionHits = [];
  private array $excluded = [];
  private ?array $countries = null;

  public function excluded(array $data): bool {
    $tok = (string) ($data['session_token'] ?? '');
    if (isset($this->excluded[$tok])) {
      return $this->excluded[$tok];
    }
    $countries = $this->excludedCountries();
    if (!$countries || (empty($data['ip']) && empty($data['geo_id']))) {
      return false;
    }
    $row = $this->sessionRows[$tok]
      ?? ($this->og->db->raw("SELECT id, utm_source, wp_user_id, flag FROM {$this->t('sessions')} WHERE session_token = ?", [$tok])[0] ?? null);
    if ($row) {
      $this->sessionRows[$tok] = $row;
      return $this->excluded[$tok] = false;
    }
    $geo = $this->og->handler('analytics:geo');
    $cc  = $geo->country($data['geo_id'] ?? $geo->resolve((string) $data['ip']));
    return $this->excluded[$tok] = $cc !== null && in_array($cc, $countries, true);
  }

  private function excludedCountries(): array {
    if ($this->countries === null) {
      $raw = function_exists('apply_filters') ? apply_filters('onlygrow_analytics_exclude_countries', []) : [];
      $this->countries = array_values(array_filter(array_map(static fn ($c) => strtoupper((string) $c), is_array($raw) ? $raw : []),
        static fn ($c) => (bool) preg_match('/^[A-Z]{2}$/', $c)));
    }
    return $this->countries;
  }

  public function wasExcluded(string $token): bool {
    return !empty($this->excluded[$token]);
  }

  public function visitor(string $token, string $at, int $flag = 0): int {
    $t  = $this->t('visitors');
    $id = $this->visitorIds[$token] ?? (int) ($this->og->db->raw("SELECT id FROM {$t} WHERE visitor_token = ?", [$token])[0]['id'] ?? 0);
    if ($id) {
      $this->visitorIds[$token] = $id;
      $this->visitorSeen[$id]   = max($this->visitorSeen[$id] ?? '', $at);
      return $id;
    }
    $this->og->db->raw(
      "INSERT INTO {$t} (visitor_token, first_seen_at, last_seen_at, flag, created_at) VALUES (?, ?, ?, ?, ?)",
      [$token, $at, $at, $flag, $this->og->date->toMysql()]
    );
    return $this->visitorIds[$token] = (int) $this->og->db->lastInsertId();
  }

  public function session(int $visitorId, array $data, string $at): int {
    $t   = $this->t('sessions');
    $now = $this->og->date->toMysql();
    $tok = (string) $data['session_token'];
    $row = $this->sessionRows[$tok]
      ?? ($this->og->db->raw("SELECT id, utm_source, wp_user_id, flag FROM {$t} WHERE session_token = ?", [$tok])[0] ?? null);

    if ($row) {
      $id = (int) $row['id'];
      if (!empty($data['wp_user_id']) && empty($row['wp_user_id'])) {
        $this->og->db->raw("UPDATE {$t} SET wp_user_id = ? WHERE id = ?", [(int) $data['wp_user_id'], $id]);
        $row['wp_user_id'] = (int) $data['wp_user_id'];
      }
      if (!empty($data['utm']) && empty($row['utm_source'])) {
        $this->updateEntry($id, $data);
        $row['utm_source'] = $data['utm']['utm_source'] ?? $row['utm_source'];
      }
      $this->sessionRows[$tok] = $row;
      $this->sessionHits[$id]  = [($this->sessionHits[$id][0] ?? 0) + 1, max($this->sessionHits[$id][1] ?? '', $at)];
      return $id;
    }

    $resources = $this->og->handler('analytics:resource');
    $utm       = $data['utm'] ?? [];
    $params    = !empty($data['params']) && is_array($data['params']) ? $data['params'] : [];
    $external  = $this->externalReferrer($data);
    $gateway   = $external ? $this->og->handler('analytics:sources-list')->payment((string) $this->og->url->domain((string) $data['referrer'])) : null;
    if ($gateway !== null) {
      $prev = $this->og->db->raw("SELECT referrer_id, utm_source, utm_medium, utm_campaign, utm_term, utm_content, entry_params FROM {$t}
        WHERE visitor_id = ? AND started_at >= ? AND started_at <= ? ORDER BY started_at DESC LIMIT 1",
        [$visitorId, gmdate('Y-m-d H:i:s', (int) strtotime($at . ' UTC') - self::RETURN_WINDOW), $at])[0] ?? null;
      $referrerId = $prev && $prev['referrer_id'] !== null ? (int) $prev['referrer_id'] : null;
      $utm        = $prev ? array_intersect_key($prev, array_flip(self::UTM_KEYS)) : [];
      $params     = ($prev ? (array) json_decode((string) ($prev['entry_params'] ?? ''), true) : []) + ['_return' => $gateway];
    } else {
      $referrerId = $external ? $resources->referrer($data['referrer']) : null;
    }
    $this->og->db->raw("
      INSERT INTO {$t}
        (visitor_id, wp_user_id, session_token, referrer_id, landing_resource_id, device_id, ip, geo_id,
         utm_source, utm_medium, utm_campaign, utm_term, utm_content, entry_params,
         started_at, ended_at, pageviews, flag, created_at)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)
    ", [
      $visitorId,
      !empty($data['wp_user_id']) ? (int) $data['wp_user_id'] : null,
      $data['session_token'],
      $referrerId,
      $resources->resource($resources->normalizeUrl($data['url']), $data['title'] ?? null),
      !empty($data['user_agent']) ? $resources->device($data['user_agent'], (int) ($data['mtp'] ?? 0), (string) ($data['ch'] ?? ''), (string) ($data['hx'] ?? '')) : null,
      !empty($data['ip']) ? $this->og->helper('analytics:settings')->storedIp((string) $data['ip']) : null,
      $data['geo_id'] ?? (!empty($data['ip']) ? $this->og->handler('analytics:geo')->resolve($data['ip'], (string) ($data['cc'] ?? '')) : null),
      $utm['utm_source'] ?? null,
      $utm['utm_medium'] ?? null,
      $utm['utm_campaign'] ?? null,
      $utm['utm_term'] ?? null,
      $utm['utm_content'] ?? null,
      $params ? json_encode($params, JSON_UNESCAPED_UNICODE) : null,
      $at,
      $at,
      (int) ($data['flag'] ?? 0),
      $now,
    ]);
    $id = (int) $this->og->db->lastInsertId();
    $this->sessionRows[$tok] = ['id' => $id, 'utm_source' => $utm['utm_source'] ?? null, 'wp_user_id' => $data['wp_user_id'] ?? null, 'flag' => (int) ($data['flag'] ?? 0)];
    return $id;
  }

  public function flagOf(string $token): int {
    return (int) ($this->sessionRows[$token]['flag'] ?? 0);
  }

  public function flush(): void {
    $now = $this->og->date->toMysql();
    foreach (array_chunk($this->visitorSeen, 300, true) as $chunk) {
      [$case, $binds] = $this->caseOf($chunk, fn ($at) => [$at]);
      $this->og->db->raw(
        "UPDATE {$this->t('visitors')} SET last_seen_at = GREATEST(last_seen_at, CASE id {$case} END)
         WHERE id IN (" . implode(', ', array_fill(0, count($chunk), '?')) . ')',
        array_merge($binds, array_keys($chunk))
      );
    }
    foreach (array_chunk($this->sessionHits, 300, true) as $chunk) {
      [$addCase, $addBinds] = $this->caseOf($chunk, fn ($h) => [$h[0]]);
      [$endCase, $endBinds] = $this->caseOf($chunk, fn ($h) => [$h[1]]);
      $this->og->db->raw(
        "UPDATE {$this->t('sessions')}
         SET pageviews = pageviews + CASE id {$addCase} END,
             ended_at  = GREATEST(COALESCE(ended_at, started_at), CASE id {$endCase} END),
             updated_at = ?
         WHERE id IN (" . implode(', ', array_fill(0, count($chunk), '?')) . ')',
        array_merge($addBinds, $endBinds, [$now], array_keys($chunk))
      );
    }
    $this->visitorSeen = [];
    $this->sessionHits = [];
  }

  private function caseOf(array $map, callable $value): array {
    $case  = [];
    $binds = [];
    foreach ($map as $id => $v) {
      $case[] = 'WHEN ? THEN ?';
      array_push($binds, (int) $id, ...$value($v));
    }
    return [implode(' ', $case), $binds];
  }

  public function markBounces(int $timeoutSeconds, int $minSeconds): int {
    $s = $this->t('sessions');
    return (int) $this->og->db->raw("
      UPDATE {$s} s SET s.is_bounce = 1, s.updated_at = ?
      WHERE s.is_bounce = 0 AND s.pageviews = 1 AND s.duration < ? AND s.ended_at < ?
        AND NOT EXISTS (SELECT 1 FROM {$this->t('events')} e WHERE e.session_id = s.id)
        AND NOT EXISTS (SELECT 1 FROM {$this->t('view_plugins')} p WHERE p.session_id = s.id AND p.action <> 'view')
    ", [$this->og->date->toMysql(), $minSeconds, $this->og->date->toMysql('@' . (time() - $timeoutSeconds))]);
  }

  private function updateEntry(int $id, array $data): void {
    $sets = [];
    $vals = [];
    foreach (self::UTM_KEYS as $k) {
      if (!empty($data['utm'][$k])) {
        $sets[] = "{$k} = ?";
        $vals[] = $data['utm'][$k];
      }
    }
    if (!empty($data['params'])) {
      $sets[] = 'entry_params = ?';
      $vals[] = json_encode($data['params'], JSON_UNESCAPED_UNICODE);
    }
    if ($sets) {
      $vals[] = $id;
      $this->og->db->raw("UPDATE {$this->t('sessions')} SET " . implode(', ', $sets) . ' WHERE id = ?', $vals);
    }
  }

  private function externalReferrer(array $data): bool {
    if (empty($data['referrer'])) {
      return false;
    }
    $ref  = $this->og->url->domain($data['referrer']);
    $self = $this->og->url->domain($data['url'] ?? '');
    return $ref && $ref !== $self;
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

