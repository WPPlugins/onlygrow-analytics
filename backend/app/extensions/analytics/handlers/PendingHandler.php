<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class PendingHandler implements OgAware {
  use OgAwareTrait;

  private const CHUNK = 500;

  private ?array $q = null;

  public function has(string $from, string $to): bool {
    foreach ($this->load()['views'] as $v) {
      if ($v['at'] >= $from && $v['at'] < $to) {
        return true;
      }
    }
    return false;
  }

  public function totals(string $from, string $to): array {
    $q   = $this->load();
    $out = ['views' => 0, 'visits' => 0, 'first' => 0, 'duration' => 0];
    foreach ($q['views'] as $v) {
      $out['views'] += (int) ($v['at'] >= $from && $v['at'] < $to);
    }
    $firstSeen = [];
    foreach ($q['new'] as $s) {
      if ($s['at'] >= $from && $s['at'] < $to) {
        $out['visits']++;
        $out['duration'] += $s['duration'];
        if (!isset($q['visitors'][$s['visitor']])) {
          $firstSeen[$s['visitor']] = true;
        }
      }
    }
    foreach ($q['old'] as $s) {
      if ($s['started_at'] >= $from && $s['started_at'] < $to) {
        $out['duration'] += $s['duration'];
      }
    }
    $out['first'] = count($firstSeen);
    return $out;
  }

  public function uniqueExtra(string $from, string $to): int {
    $q      = $this->load();
    $tokens = [];
    foreach ($q['new'] as $s) {
      if ($s['at'] >= $from && $s['at'] < $to) {
        $tokens[$s['visitor']] = true;
      }
    }
    if (!$tokens) {
      return 0;
    }
    $ids = array_filter(array_map(fn ($t) => $q['visitors'][$t]['id'] ?? null, array_keys($tokens)));
    $had = [];
    foreach (array_chunk(array_values($ids), self::CHUNK) as $chunk) {
      foreach ($this->og->db->raw(
        "SELECT DISTINCT visitor_id FROM {$this->t('sessions')} WHERE visitor_id IN ({$this->marks($chunk)}) AND started_at >= ? AND started_at < ?"
          . $this->og->helper('analytics:flag')->clean(),
        array_merge($chunk, [$from, $to])
      ) as $r) {
        $had[(int) $r['visitor_id']] = true;
      }
    }
    $n = 0;
    foreach (array_keys($tokens) as $t) {
      $n += (int) !isset($had[(int) ($q['visitors'][$t]['id'] ?? 0)]);
    }
    return $n;
  }

  public function hourly(string $from, string $to): array {
    $q   = $this->load();
    $out = ['views' => [], 'visits' => [], 'first' => [], 'dur' => [], 'unique' => []];
    foreach ($q['views'] as $v) {
      if ($v['at'] >= $from && $v['at'] < $to) {
        $h = substr($v['at'], 0, 13);
        $out['views'][$h] = ($out['views'][$h] ?? 0) + 1;
      }
    }
    $seen = [];
    foreach ($q['new'] as $s) {
      if ($s['at'] >= $from && $s['at'] < $to) {
        $h = substr($s['at'], 0, 13);
        $out['visits'][$h] = ($out['visits'][$h] ?? 0) + 1;
        $out['dur'][$h]    = [($out['dur'][$h][0] ?? 0) + $s['duration'], ($out['dur'][$h][1] ?? 0) + 1];
        $out['unique'][$h][$s['visitor']] = true;
        if (!isset($q['visitors'][$s['visitor']]) && !isset($seen[$s['visitor']])) {
          $seen[$s['visitor']] = true;
          $out['first'][$h]    = ($out['first'][$h] ?? 0) + 1;
        }
      }
    }
    return $out;
  }

  public function pages(string $list, string $from, string $to, ?string $like = null): array {
    $q   = $this->load();
    $add = [];
    $put = function (array $page, int $n) use (&$add, $like) {
      if ($like !== null && stripos($page['url'], $like) === false) {
        return;
      }
      $k = $page['rid'] ? (string) $page['rid'] : 'u:' . $page['url'];
      $add[$k] = ['k' => $k, 'n' => ($add[$k]['n'] ?? 0) + $n, 'url' => $page['url'], 'title' => $page['title']];
    };
    if ($list === 'notfound') {
      foreach ($q['views'] as $v) {
        if ($v['nf'] && $v['at'] >= $from && $v['at'] < $to) {
          $put($v, 1);
        }
      }
    } elseif ($list === 'top') {
      foreach (array_merge($q['new'], $q['old']) as $s) {
        foreach ($s['pages'] as $key => $p) {
          if ($p['at'] >= $from && $p['at'] < $to && !isset($s['seen'][$key])) {
            $put($p, 1);
          }
        }
      }
    } elseif ($list === 'entry') {
      foreach ($q['new'] as $s) {
        if ($s['at'] >= $from && $s['at'] < $to) {
          $put($s['landing'], 1);
        }
      }
    } else {
      foreach ($q['new'] as $s) {
        if ($s['at'] >= $from && $s['at'] < $to) {
          $put($s['last'], 1);
        }
      }
      foreach ($q['old'] as $s) {
        if ($s['last'] !== null && $s['started_at'] >= $from && $s['started_at'] < $to && $s['db_last'] !== $s['last']['rid']) {
          $put($s['last'], 1);
          if ($s['db_last']) {
            $put(['rid' => $s['db_last'], 'url' => '', 'title' => ''], -1);
          }
        }
      }
    }
    return array_values($add);
  }

  public function sources(string $list, string $from, string $to): array {
    $rows = array_values(array_filter($this->load()['new'], fn ($s) => $s['at'] >= $from && $s['at'] < $to));
    if (!$rows) {
      return [];
    }
    $helper = $this->og->helper('analytics:source');
    [$case, $params] = $list === 'channels' ? $helper->channelSql() : $helper->sourceSql();
    $out = [];
    foreach (array_chunk($rows, self::CHUNK) as $chunk) {
      [$derived, $binds] = $this->derived($chunk);
      foreach ($this->og->db->raw(
        "SELECT {$case} AS k, COUNT(*) AS n FROM ({$derived}) s JOIN ({$derived}) r ON r.i = s.i GROUP BY k",
        array_merge($params, $binds, $binds)
      ) as $r) {
        $out[(string) $r['k']] = ['k' => (string) $r['k'], 'n' => ($out[(string) $r['k']]['n'] ?? 0) + (int) $r['n']];
      }
    }
    return array_values($out);
  }

  public function devices(string $col, string $from, string $to): array {
    $d   = $this->og->helper('analytics:device');
    $out = [];
    foreach ($this->load()['new'] as $s) {
      if ($s['at'] >= $from && $s['at'] < $to) {
        $r  = $d->detect($s['ua'], $s['mtp'], $s['ch'], $s['hx']);
        $k  = (string) (match ($col) { 'browser' => $r['browser'], 'os' => $r['os'], default => $r['type'] } ?: 'Unknown');
        $out[$k] = ['k' => $k, 'n' => ($out[$k]['n'] ?? 0) + 1];
      }
    }
    return array_values($out);
  }

  public function geo(?string $col, string $from, string $to): array {
    $geo = $this->og->handler('analytics:geo');
    $ids = [];
    foreach ($this->load()['new'] as $s) {
      if ($s['at'] >= $from && $s['at'] < $to) {
        $gid = $s['ip'] !== '' ? $geo->resolve($s['ip']) : null;
        $ids[(int) $gid] = ($ids[(int) $gid] ?? 0) + 1;
      }
    }
    $info = [];
    $known = array_values(array_filter(array_keys($ids)));
    foreach (array_chunk($known, self::CHUNK) as $chunk) {
      foreach ($this->og->db->raw(
        "SELECT id, country_code, region, city FROM {$this->t('geolocations')} WHERE id IN ({$this->marks($chunk)})", $chunk
      ) as $r) {
        $info[(int) $r['id']] = $r;
      }
    }
    $out = [];
    foreach ($ids as $gid => $n) {
      $g    = $info[$gid] ?? [];
      $cc   = strtoupper((string) ($g['country_code'] ?? ''));
      $name = $col !== null ? (string) ($g[$col] ?? '') : '';
      if ($col !== null && $name === '') {
        continue;
      }
      $k = $col === null ? $cc : $cc . '|' . $name;
      $out[$k] = ['cc' => $cc, 'name' => $name, 'n' => ($out[$k]['n'] ?? 0) + $n];
    }
    return array_values($out);
  }

  public function viewsByPost(): array {
    $q   = $this->load();
    $by  = [];
    $url = [];
    foreach ($q['views'] as $v) {
      $by[$v['hash']] = ($by[$v['hash']] ?? 0) + 1;
      $url[$v['hash']] = $v['url'];
    }
    $out = [];
    foreach ($by as $hash => $n) {
      $pid = $q['posts'][$hash] ?? null;
      if ($pid === null && function_exists('url_to_postid')) {
        $pid = (int) url_to_postid($url[$hash]);
      }
      if ($pid > 0) {
        $out[$pid] = ($out[$pid] ?? 0) + $n;
      }
    }
    return $out;
  }

  private function load(): array {
    if ($this->og->handler('analytics:segment')->active()) {
      return ['views' => [], 'new' => [], 'old' => [], 'visitors' => [], 'posts' => []];
    }
    if ($this->q !== null) {
      return $this->q;
    }
    $resources = $this->og->handler('analytics:resource');
    $pv = [];
    $hb = [];
    $file  = $this->og->file;
    $track = $this->og->load('handler', 'analytics:track');
    $dir   = $this->og->storage($track::QUEUE);
    $files = array_merge($file->files($dir, 'tracking-*.processing'), $file->files($dir, 'tracking-*.jsonl'));
    sort($files);
    foreach ($files as $path) {
      foreach (explode("\n", (string) $file->read($path, '')) as $line) {
        $d = $line !== '' ? json_decode($line, true) : null;
        if (!is_array($d) || empty($d['session_token'])) {
          continue;
        }
        if (($d['action'] ?? '') === 'pageview' && !empty($d['view_token']) && !empty($d['url'])) {
          $pv[] = $d;
        } elseif (($d['action'] ?? '') === 'heartbeat' && !empty($d['view_token'])) {
          $hb[$d['view_token']] = max($hb[$d['view_token']] ?? 0, (int) ($d['duration'] ?? 0));
        }
      }
    }

    $done = $this->existing('views', 'view_token', array_column($pv, 'view_token'), 'view_token, session_id, view_duration');
    $sessions = $this->existing('sessions', 'session_token', array_column($pv, 'session_token'), 'session_token, id, started_at, flag');

    $exclude = $this->og->helper('analytics:flag')->excluded();
    if ($exclude) {
      $flagged = [];
      foreach ($pv as $d) {
        if ((int) ($d['flag'] ?? 0) > 0) {
          $flagged[(string) $d['session_token']] = true;
        }
      }
      foreach ($sessions as $tok => $row) {
        if ((int) $row['flag'] > 0) {
          $flagged[(string) $tok] = true;
        }
      }
      $pv = array_values(array_filter($pv, fn ($d) => !isset($flagged[(string) $d['session_token']])));
    }
    $visitors = $this->existing('visitors', 'visitor_token', array_column($pv, 'visitor_token'), 'visitor_token, id');

    $views = [];
    $new   = [];
    $old   = [];
    foreach ($pv as $d) {
      if (isset($done[$d['view_token']])) {
        continue;
      }
      $at   = $this->og->date->toMysql('@' . (int) ($d['timestamp'] ?? time()));
      $url  = $resources->normalizeUrl((string) $d['url']);
      $page = ['url' => $url, 'title' => (string) ($d['title'] ?? ''), 'hash' => md5($url), 'rid' => 0, 'at' => $at];
      $views[] = ['at' => $at, 'hash' => $page['hash'], 'url' => $url, 'title' => $page['title'], 'rid' => 0,
        'nf' => in_array((int) ($d['page_status'] ?? 200), [404, 410], true)];
      $tok = (string) $d['session_token'];
      $dur = $hb[$d['view_token']] ?? 0;
      if (isset($sessions[$tok])) {
        $old[$tok] ??= ['id' => (int) $sessions[$tok]['id'], 'started_at' => (string) $sessions[$tok]['started_at'], 'pages' => [], 'seen' => [], 'last' => null, 'db_last' => 0, 'duration' => 0];
        $old[$tok]['pages'][$page['hash']] ??= $page;
        $old[$tok]['last']      = $page;
        $old[$tok]['duration'] += $dur;
      } else {
        if (!isset($new[$tok])) {
          $utm   = (array) ($d['utm'] ?? []);
          $refHost = (string) $this->og->url->domain((string) ($d['referrer'] ?? ''));
          $self    = (string) $this->og->url->domain((string) $d['url']);
          $new[$tok] = [
            'at' => $at, 'visitor' => (string) ($d['visitor_token'] ?? ''), 'pages' => [], 'seen' => [],
            'landing' => $page, 'last' => $page, 'duration' => 0,
            'ua' => (string) ($d['user_agent'] ?? ''), 'mtp' => (int) ($d['mtp'] ?? 0), 'ch' => (string) ($d['ch'] ?? ''),
            'hx' => (string) ($d['hx'] ?? ''),
            'ip' => (string) ($d['ip'] ?? ''),
            'utm_source' => $utm['utm_source'] ?? null, 'utm_medium' => $utm['utm_medium'] ?? null,
            'entry_params' => !empty($d['params']) ? json_encode($d['params'], JSON_UNESCAPED_UNICODE) : null,
            'domain' => $refHost !== '' && $refHost !== $self ? $refHost : null,
            'full_url' => (string) ($d['referrer'] ?? ''),
          ];
        }
        $new[$tok]['pages'][$page['hash']] ??= $page;
        $new[$tok]['last']      = $page;
        $new[$tok]['duration'] += $dur;
      }
    }
    foreach ($pv as $d) {
      if (!isset($done[$d['view_token']])) {
        unset($hb[$d['view_token']]);
      }
    }
    if ($hb) {
      $sidTok = [];
      foreach ($sessions as $tok => $row) {
        $sidTok[(int) $row['id']] = (string) $tok;
      }
      foreach ($this->existing('views', 'view_token', array_keys($hb), 'view_token, session_id, view_duration, flag') as $vt => $row) {
        if ($exclude && (int) $row['flag'] > 0) {
          continue;
        }
        $delta = $hb[$vt] - (int) $row['view_duration'];
        $sid   = (int) $row['session_id'];
        if ($delta <= 0) {
          continue;
        }
        if (!isset($sidTok[$sid])) {
          $s = $this->og->db->raw("SELECT session_token, started_at FROM {$this->t('sessions')} WHERE id = ?", [$sid])[0] ?? null;
          if (!$s) {
            continue;
          }
          $sidTok[$sid] = (string) $s['session_token'];
          $sessions[$sidTok[$sid]] = ['id' => $sid, 'started_at' => (string) $s['started_at']];
        }
        $tok = $sidTok[$sid];
        $old[$tok] ??= ['id' => $sid, 'started_at' => (string) $sessions[$tok]['started_at'], 'pages' => [], 'seen' => [], 'last' => null, 'db_last' => 0, 'duration' => 0];
        $old[$tok]['duration'] += $delta;
      }
    }

    $hashes = [];
    foreach ($views as $v) {
      $hashes[$v['hash']] = true;
    }
    foreach (array_merge($new, $old) as $s) {
      foreach ($s['pages'] as $h => $p) {
        $hashes[$h] = true;
      }
    }
    $rid  = [];
    $post = [];
    foreach (array_chunk(array_keys($hashes), self::CHUNK) as $chunk) {
      foreach ($this->og->db->raw("SELECT id, url_hash, post_id FROM {$this->t('resources')} WHERE url_hash IN ({$this->marks($chunk)})", $chunk) as $r) {
        $rid[$r['url_hash']] = (int) $r['id'];
        $post[$r['url_hash']] = $r['post_id'] === null ? null : (int) $r['post_id'];
      }
    }
    $fix = function (array &$s) use ($rid) {
      foreach ($s['pages'] as $h => &$p) {
        $p['rid'] = $rid[$h] ?? 0;
      }
      unset($p);
      foreach (['landing', 'last'] as $k) {
        if (!empty($s[$k])) {
          $s[$k]['rid'] = $rid[$s[$k]['hash']] ?? 0;
        }
      }
    };
    foreach ($views as &$v) {
      $v['rid'] = $rid[$v['hash']] ?? 0;
    }
    unset($v);
    foreach ($new as &$s) {
      $fix($s);
    }
    unset($s);
    foreach ($old as &$s) {
      $fix($s);
    }
    unset($s);

    if ($old) {
      $sids = array_map(fn ($s) => $s['id'], $old);
      $tok  = array_flip($sids);
      foreach (array_chunk(array_values($sids), self::CHUNK) as $chunk) {
        foreach ($this->og->db->raw(
          "SELECT DISTINCT v.session_id, r.url_hash FROM {$this->t('views')} v JOIN {$this->t('resources')} r ON r.id = v.resource_id
           WHERE v.session_id IN ({$this->marks($chunk)})", $chunk
        ) as $r) {
          $old[$tok[(int) $r['session_id']]]['seen'][$r['url_hash']] = true;
        }
        foreach ($this->og->db->raw(
          "SELECT v.session_id, v.resource_id FROM {$this->t('views')} v
           JOIN (SELECT session_id, MAX(id) AS id FROM {$this->t('views')} WHERE session_id IN ({$this->marks($chunk)}) GROUP BY session_id) m ON m.id = v.id",
          $chunk
        ) as $r) {
          $old[$tok[(int) $r['session_id']]]['db_last'] = (int) $r['resource_id'];
        }
      }
    }

    return $this->q = ['views' => $views, 'new' => array_values($new), 'old' => array_values($old), 'visitors' => $visitors, 'posts' => $post];
  }

  private function existing(string $table, string $col, array $values, string $select): array {
    $values = array_values(array_unique(array_filter(array_map('strval', $values))));
    $out    = [];
    foreach (array_chunk($values, self::CHUNK) as $chunk) {
      foreach ($this->og->db->raw("SELECT {$select} FROM {$this->t($table)} WHERE {$col} IN ({$this->marks($chunk)})", $chunk) as $r) {
        $out[(string) $r[$col]] = $r;
      }
    }
    return $out;
  }

  private function derived(array $rows): array {
    $sql   = [];
    $binds = [];
    foreach ($rows as $i => $s) {
      $sql[] = 'SELECT ? AS i, ? AS utm_source, ? AS utm_medium, ? AS entry_params, ? AS referrer_id, ? AS domain, ? AS full_url';
      array_push($binds, $i, $s['utm_source'], $s['utm_medium'], $s['entry_params'], $s['domain'] !== null ? 1 : null, $s['domain'], $s['full_url']);
    }
    return [implode(' UNION ALL ', $sql), $binds];
  }

  private function marks(array $values): string {
    return implode(', ', array_fill(0, count($values), '?'));
  }

  private function t(string $table): string {
    return $this->og->db->prefixFor('app') . $table;
  }
}

