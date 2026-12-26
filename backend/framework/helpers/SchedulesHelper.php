<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;
use Og;

final class SchedulesHelper implements OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework', 'module' => 'schedules'];

  public function syncDeclared(): void {
    foreach ($this->collectDeclared() as $def) {
      $this->upsertDeclared($def, (string) $def['extension']);
    }
  }

  public function catalog(): array {
    $out = [];
    foreach ($this->collectDeclared() as $def) {
      $target = (string) $def['target'];
      $title  = (string) ($def['title'] ?? $target);
      $out[] = [
        'target'      => $target,
        'title'       => $title,
        'label'       => $title . ' (' . $target . ')',
        'description' => $def['description'] ?? null,
        'cron'        => (string) ($def['cron'] ?? ''),
        'extension'   => (string) $def['extension'],
      ];
    }
    return $out;
  }

  private function collectDeclared(): array {
    $sources = [
      ['file' => Og::framework('schedules.php'),        'ext' => ''],
      ['file' => $this->og->middleDir('schedules.php'), 'ext' => ''],
    ];
    foreach ($this->og->activeExtensions() as $ext) {
      $sources[] = ['file' => $this->og->appDir("extensions/{$ext}/schedules.php"), 'ext' => $ext];
    }

    $defs = [];
    foreach ($sources as $src) {
      if (!is_file($src['file'])) {
        continue;
      }
      foreach ((array) require $src['file'] as $def) {
        $def = (array) $def;
        if (empty($def['target'])) {
          continue;
        }
        $def['extension'] = $src['ext'];
        $defs[] = $def;
      }
    }
    return $defs;
  }

  public function due(): array {
    $rows = $this->table()
      ->where('plugin', $this->og->slug())
      ->where('enabled', 1)
      ->whereNotNull('next_run_at')
      ->where('next_run_at', '<=', $this->og->date->toMysql())
      ->orderBy('next_run_at')
      ->get();

    return $this->sortByDependency($rows);
  }

  private function sortByDependency(array $rows): array {
    if (count($rows) < 2) {
      return $rows;
    }

    $byCode  = [];
    foreach ($rows as $row) {
      $byCode[(string) $row['code']] = $row;
    }

    $sorted  = [];
    $done    = [];
    $marking = [];

    $visit = function (array $row) use (&$visit, &$sorted, &$done, &$marking, $byCode): void {
      $code = (string) $row['code'];
      if (isset($done[$code]) || isset($marking[$code])) {
        return;
      }
      $marking[$code] = true;

      $parent = (string) ($row['depends_on'] ?? '');
      if ($parent !== '' && isset($byCode[$parent])) {
        $visit($byCode[$parent]);
      }

      unset($marking[$code]);
      $done[$code] = true;
      $sorted[]    = $row;
    };

    foreach ($rows as $row) {
      $visit($row);
    }

    if (count($sorted) !== count($rows)) {
      $this->og->log->warning('ciclo de dependencias entre schedules: se promueven sin ordenar', [
        'esperadas' => count($rows),
        'ordenadas' => count($sorted),
      ], self::LOG);
      return $rows;
    }

    return $sorted;
  }

  public function dependencyCheck(array $row): array {
    $parentCode = trim((string) ($row['depends_on'] ?? ''));
    if ($parentCode === '') {
      return ['go', null];
    }

    $parent = $this->table()
      ->where('plugin', $this->og->slug())
      ->where('code', $parentCode)
      ->first();

    if (!$parent) {
      $this->og->log->warning('schedule depende de un code que no existe: se ignora la dependencia', [
        'code'       => $row['code']   ?? null,
        'depends_on' => $parentCode,
      ], self::LOG);
      return ['go', null];
    }

    if ((int) ($parent['enabled'] ?? 0) !== 1) {
      return ['go', null];
    }

    $fresh = $row['depends_fresh'] !== null ? (int) $row['depends_fresh'] : null;

    $since = $fresh !== null ? $this->minutesAgo($fresh) : ($row['last_run_at'] ?? null);

    if ($this->parentFinishedAfter($parent, $since)) {
      return ['go', null];
    }

    if ($this->parentQueued($parent)) {
      return ['go', null];
    }

    $why = $fresh !== null
      ? "lo último de «{$parentCode}» tiene más de {$fresh} min"
      : "«{$parentCode}» todavía no ha terminado";

    return $this->occurrenceExpired($row)
      ? ['go',   $why]
      : ['wait', $why];
  }

  private function occurrenceExpired(array $row): bool {
    $next = $this->og->cron->next((string) $row['cron'], $this->og->date->timestamp((string) $row['next_run_at']));
    return $next !== null && $next <= $this->og->date->timestamp();
  }

  public function markWaiting(array $row, string $reason): void {
    $this->table()->where('id', (int) $row['id'])->update([
      'last_status' => 'waiting',
      'updated_at'  => $this->og->date->toMysql(),
    ]);

    $this->og->log->info('schedule en espera de su dependencia: ' . $reason, [
      'code'       => $row['code'] ?? null,
      'depends_on' => $row['depends_on'] ?? null,
    ], self::LOG);
  }

  private function minutesAgo(int $minutes): string {
    return gmdate('Y-m-d H:i:s', $this->og->date->timestamp() - ($minutes * 60));
  }

  private function parentQueued(array $parent): bool {
    return $this->og->db()->table('jobs')
      ->where('plugin', $this->og->slug())
      ->where('unique_key', 'LIKE', 'sched:' . (int) $parent['id'] . ':%')
      ->whereIn('state', ['pending', 'reserved'])
      ->first() !== null;
  }

  private function parentFinishedAfter(array $parent, ?string $since): bool {
    $q = $this->og->db()->table('jobs')
      ->where('plugin', $this->og->slug())
      ->where('unique_key', 'LIKE', 'sched:' . (int) $parent['id'] . ':%')
      ->where('state', '=', 'done');

    if ($since !== null && $since !== '') {
      $q = $q->where('updated_at', '>', $since);
    }
    return $q->first() !== null;
  }

  public function markQueued(array $row): bool {
    $now  = $this->og->date->toMysql();
    $once = (int) ($row['run_once'] ?? 0) === 1;
    $next = $once ? null : $this->nextRun((string) $row['cron']);

    $affected = $this->table()
      ->where('id', (int) $row['id'])
      ->where('next_run_at', $row['next_run_at'])
      ->update([
        'last_run_at' => $now,
        'last_status' => 'queued',
        'next_run_at' => $next,
        'enabled'     => $once ? 0 : (int) $row['enabled'],
        'updated_at'  => $now,
      ]);

    return $affected >= 1;
  }

  public function listFor(array $filters = []): array {
    $q = $this->table()->where('plugin', $this->og->slug());

    $text = trim((string) ($filters['q'] ?? ''));
    if ($text !== '') {
      $like = '%' . $text . '%';
      $q = $q->where(fn ($g) => $g->where('title', 'like', $like)
        ->orWhere('description', 'like', $like)
        ->orWhere('target', 'like', $like)
        ->orWhere('cron', 'like', $like));
    }

    $scope = (string) ($filters['scope'] ?? '');
    if ($scope === 'system')    $q = $q->where('extension', '');
    if ($scope === 'extension') $q = $q->where('extension', '!=', '');

    $ext = trim((string) ($filters['extension'] ?? ''));
    if ($ext !== '') $q = $q->where('extension', $ext === '_system' ? '' : $ext);

    $enabled = (string) ($filters['enabled'] ?? '');
    if ($enabled === '0' || $enabled === '1') $q = $q->where('enabled', (int) $enabled);

    $within = (int) ($filters['within'] ?? 0);
    if ($within > 0) {
      $q = $q->whereNotNull('next_run_at')
        ->where('next_run_at', '<=', $this->og->date->toMysql('@' . (time() + $within * 3600)));
    }

    $page    = max(1, (int) ($filters['page'] ?? 1));
    $perPage = min(200, max(1, (int) ($filters['per_page'] ?? 50)));
    return $q->orderBy('title')->paginate($page, $perPage);
  }

  public function extensions(): array {
    $rows = $this->table()->select('extension')->distinct()
      ->where('plugin', $this->og->slug())->where('extension', '!=', '')
      ->orderBy('extension')->get();
    return array_values(array_map(fn ($r) => (string) $r['extension'], $rows));
  }

  public function create(array $data): int {
    $now  = $this->og->date->toMysql();
    $cron = trim((string) ($data['cron'] ?? ''));

    return (int) $this->table()->insert([
      'plugin'      => $this->og->slug(),
      'extension'   => (string) ($data['extension'] ?? ''),
      'code'        => $this->uniqueCode((string) ($data['code'] ?? ('manual-' . substr(md5($now . wp_rand()), 0, 8)))),
      'title'       => (string) ($data['title'] ?? 'Tarea'),
      'description' => $data['description'] ?? null,
      'target'      => (string) ($data['target'] ?? ''),
      'payload'     => isset($data['payload']) ? json_encode($data['payload'], JSON_UNESCAPED_UNICODE) : null,
      'queue'       => (string) ($data['queue'] ?? 'default'),
      'cron'        => $cron,
      'enabled'     => (int) ($data['enabled'] ?? 1),
      'run_once'    => (int) ($data['run_once'] ?? 0),
      'source'      => 'manual',
      'next_run_at' => $this->nextRun($cron),
      'created_at'  => $now,
    ]);
  }

  public function update(int $id, array $data): bool {
    $row = $this->table()->where('plugin', $this->og->slug())->where('id', $id)->first();
    if (!$row) {
      return false;
    }

    $now = $this->og->date->toMysql();
    $set = ['updated_at' => $now];

    foreach (['title', 'description'] as $k) {
      if (array_key_exists($k, $data)) {
        $set[$k] = $data[$k];
      }
    }
    if (array_key_exists('enabled', $data)) {
      $set['enabled'] = (int) $data['enabled'];
    }
    if (array_key_exists('run_once', $data)) {
      $set['run_once'] = (int) $data['run_once'];
    }
    if (array_key_exists('cron', $data)) {
      $cron = trim((string) $data['cron']);
      $set['cron']        = $cron;
      $set['next_run_at'] = $this->nextRun($cron);
    }
    if (($row['source'] ?? 'manual') === 'manual') {
      if (array_key_exists('target', $data) && trim((string) $data['target']) !== '') {
        $set['target'] = trim((string) $data['target']);
      }
      if (array_key_exists('queue', $data)) {
        $set['queue'] = trim((string) $data['queue']) ?: 'default';
      }
    }

    $this->table()->where('id', $id)->update($set);
    return true;
  }

  public function remove(int $id): bool {
    $affected = $this->table()
      ->where('plugin', $this->og->slug())
      ->where('id', $id)
      ->where('source', 'manual')
      ->delete();
    return $affected >= 1;
  }

  public function runNow(int $id): bool {
    $row = $this->table()->where('plugin', $this->og->slug())->where('id', $id)->first();
    if (!$row) {
      return false;
    }

    $payload = $row['payload'] ? (json_decode((string) $row['payload'], true) ?: []) : [];
    $this->og->jobs->push((string) $row['target'], $payload, [
      'queue'     => (string) $row['queue'],
      'extension' => (string) $row['extension'],
      'unique'    => 'sched:' . (int) $row['id'] . ':manual:' . $this->og->date->timestamp(),
    ]);

    $now = $this->og->date->toMysql();
    $this->table()->where('id', $id)->update(['last_run_at' => $now, 'last_status' => 'queued', 'updated_at' => $now]);
    return true;
  }

  private function upsertDeclared(array $def, string $ext): void {
    $code = trim((string) ($def['code'] ?? ''));
    if ($code === '' || empty($def['target']) || empty($def['cron'])) {
      $this->og->log->warning('schedule declarado inválido (falta code/target/cron)', ['def' => $def], self::LOG);
      return;
    }

    $now     = $this->og->date->toMysql();
    $payload = isset($def['payload']) ? json_encode($def['payload'], JSON_UNESCAPED_UNICODE) : null;
    $exists  = $this->table()->where('plugin', $this->og->slug())->where('code', $code)->first();

    if (isset($def['description']) && mb_strlen((string) $def['description']) > 255) {
      $this->og->log->warning('descripción de schedule demasiado larga, se recorta a 255', [
        'code'   => $code,
        'length' => mb_strlen((string) $def['description']),
      ], self::LOG);
      $def['description'] = mb_substr((string) $def['description'], 0, 252) . '...';
    }

    if ($exists) {
      $this->table()->where('id', (int) $exists['id'])->update([
        'title'             => (string) ($def['title'] ?? $exists['title']),
        'description'       => $def['description'] ?? $exists['description'],
        'target'            => (string) $def['target'],
        'payload'           => $payload,
        'queue'             => (string) ($def['queue'] ?? 'default'),
        'extension'         => $ext,
        'depends_on'        => $def['depends_on'] ?? null,
        'depends_fresh'     => isset($def['depends_fresh']) ? (int) $def['depends_fresh'] : null,
        'updated_at'        => $now,
      ]);
      return;
    }

    $cron = (string) $def['cron'];
    $this->table()->insert([
      'plugin'      => $this->og->slug(),
      'extension'   => $ext,
      'code'        => $code,
      'title'       => (string) ($def['title'] ?? $code),
      'description' => $def['description'] ?? null,
      'target'      => (string) $def['target'],
      'payload'     => $payload,
      'queue'       => (string) ($def['queue'] ?? 'default'),
      'cron'        => $cron,
      'depends_on'    => $def['depends_on'] ?? null,
      'depends_fresh' => isset($def['depends_fresh']) ? (int) $def['depends_fresh'] : null,
      'enabled'     => (int) ($def['enabled'] ?? 1),
      'run_once'    => (int) ($def['run_once'] ?? 0),
      'source'      => 'declared',
      'next_run_at' => $this->nextRun($cron),
      'created_at'  => $now,
    ]);
  }

  private function nextRun(string $cron): ?string {
    $ts = $this->og->cron->next($cron);
    return $ts === null ? null : gmdate('Y-m-d H:i:s', $ts);
  }

  private function uniqueCode(string $base): string {
    $code = $base;
    $i    = 1;
    while ($this->table()->where('plugin', $this->og->slug())->where('code', $code)->exists()) {
      $code = $base . '-' . (++$i);
    }
    return $code;
  }

  private function table() {
    return $this->og->db()->table('schedules');
  }
}

