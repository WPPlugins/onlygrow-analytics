<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class JobsHelper implements OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework', 'module' => 'jobs'];

  private string $scope = '';

  public function __invoke(string $extension): self {
    $clone = clone $this;
    $clone->scope = trim($extension);
    return $clone;
  }

  public function push(string $job, array $payload = [], array $opts = []): int {
    $db  = $this->og->db();
    $now = $this->og->date->toMysql();

    $unique = isset($opts['unique']) ? (string) $opts['unique'] : null;

    $availableAt = match (true) {
      isset($opts['at'])           => $this->og->date->toMysql((string) $opts['at']),
      isset($opts['delay'])        => gmdate('Y-m-d H:i:s', $this->og->date->timestamp() + (int) $opts['delay']),
      default                      => $now,
    };

    $context = [
      'locale'   => $this->og->config('app.lang'),
      'timezone' => $this->og->date->userTimezone(),
    ] + (array) ($opts['context'] ?? []);

    try {
      $id = $db->table('jobs')->{$unique === null ? 'insert' : 'insertIgnore'}([
        'plugin'       => $this->og->slug(),
        'extension'    => (string) ($opts['extension'] ?? $this->scope),
        'queue'        => (string) ($opts['queue'] ?? 'default'),
        'job'          => $job,
        'payload'      => $this->encode($payload),
        'context'      => $this->encode($context),
        'user_id'      => $opts['user'] ?? $this->og->auth->id(),
        'state'        => 'pending',
        'attempts'     => 0,
        'max_attempts' => (int) ($opts['maxAttempts'] ?? 3),
        'unique_key'   => $unique,
        'available_at' => $availableAt,
        'created_at'   => $now,
      ]);

    } catch (\Throwable $e) {
      if ($unique === null || !$this->isDuplicate($e)) {
        throw $e;
      }

      return $this->alreadyQueued($db, $job, $unique);
    }

    if ((int) $id === 0 && $unique !== null) {
      return $this->alreadyQueued($db, $job, $unique);
    }

    $this->og->log->info('job encolado', [
      'job'    => $job,
      'queue'  => $opts['queue'] ?? 'default',
      'job_id' => $id,
    ], self::LOG);

    return (int) $id;
  }

  private function alreadyQueued($db, string $job, string $unique): int {
    $this->og->log->warning('Job ya encolado: no se duplica', [
      'job'    => $job,
      'unique' => $unique,
    ], self::LOG);

    return (int) $db->table('jobs')->where('unique_key', $unique)->value('id');
  }

  private function isDuplicate(\Throwable $e): bool {
    for ($ex = $e; $ex !== null; $ex = $ex->getPrevious()) {
      if ($ex instanceof \PDOException && (string) $ex->getCode() === '23000') {
        return true;
      }
    }
    return false;
  }

  public function work(int $budgetSeconds = 25): int {
    $budget = max(1, $budgetSeconds);
    $start  = $this->og->date->timestamp();
    $slow   = array_values(array_filter(array_map(
      'strval', (array) $this->og->config('cron.slow_queues', ['ai'])
    )));

    $this->reap();

    if ($slow === []) {
      return $this->drain([], false, $start + $budget);
    }

    $share = min(0.9, max(0.1, (float) $this->og->config('cron.slow_share', 0.4)));

    $done  = $this->drain($slow, false, $start + (int) round($budget * (1 - $share)));
    $done += $this->drain($slow, true,  $start + $budget);

    return $done;
  }

  private function drain(array $slowQueues, bool $only, int $deadline): int {
    $db   = $this->og->db();
    $done = 0;

    while ($this->og->date->timestamp() < $deadline) {
      $now = $this->og->date->toMysql();
      $q   = $db->table('jobs')
        ->where('plugin', $this->og->slug())
        ->where('state', 'pending')
        ->where('available_at', '<=', $now);

      if ($slowQueues !== []) {
        $q = $only ? $q->whereIn('queue', $slowQueues) : $q->whereNotIn('queue', $slowQueues);
      }

      $row = $q->orderBy('available_at')
        ->orderBy('id')
        ->first();

      if (!$row) {
        break;
      }

      $claimed = $db->table('jobs')
        ->where('id', (int) $row['id'])
        ->where('state', 'pending')
        ->update(['state' => 'reserved', 'reserved_at' => $now, 'attempts' => (int) $row['attempts'] + 1, 'updated_at' => $now]);

      if ($claimed < 1) {
        continue;
      }

      $this->runOne($row, (int) $row['attempts'] + 1);
      $done++;
    }

    return $done;
  }

  public function reap(int $staleSeconds = 600): int {
    $db     = $this->og->db();
    $now    = $this->og->date->toMysql();
    $cutoff = gmdate('Y-m-d H:i:s', $this->og->date->timestamp() - max(1, $staleSeconds));

    $stale = $db->table('jobs')
      ->where('plugin', $this->og->slug())
      ->where('state', 'reserved')
      ->where('reserved_at', '<', $cutoff)
      ->get();

    $reaped = 0;
    foreach ($stale as $row) {
      $retry = (int) $row['attempts'] < (int) $row['max_attempts'];
      $reaped += $db->table('jobs')
        ->where('id', (int) $row['id'])
        ->where('state', 'reserved')
        ->update([
          'state'        => $retry ? 'pending' : 'failed',
          'available_at' => $retry ? $now : ($row['available_at'] ?? $now),
          'reserved_at'  => null,
          'result'       => $this->encode(['ok' => false, 'zombie' => true,
                              'error' => 'El worker murió con el job reservado; '
                                       . ($retry ? 're-encolado' : 'agotó los intentos')]),
          'updated_at'   => $now,
        ]);
    }

    if ($reaped > 0) {
      $this->og->log->warning('jobs zombie rescatados (worker muerto con la reserva puesta)',
        ['reaped' => $reaped, 'stale_seconds' => $staleSeconds], self::LOG);
    }
    return $reaped;
  }

  private function runOne(array $row, int $attempts): void {
    $db    = $this->og->db();
    $now   = $this->og->date->toMysql();
    $since = \OgDb::stats();
    try {
      $this->runOneMeasured($row, $attempts, $db, $now);
    } finally {
      $db->volume('job:' . $row['job'] . '#' . $row['id'], $since);
    }
  }

  private function runOneMeasured(array $row, int $attempts, $db, string $now): void {

    try {
      [$ref, $method] = $this->splitTarget((string) $row['job']);
      $handler = $this->og->handler($ref);
      if (!method_exists($handler, $method)) {
        throw new \RuntimeException("El handler '{$ref}' no tiene el método '{$method}' (job #{$row['id']}).");
      }

      $payload = $this->decode($row['payload'] ?? null);
      $context = $this->decode($row['context'] ?? null);
      $result  = $handler->{$method}($payload, $context);

      $postpone = is_array($result) ? (int) ($result['postpone'] ?? 0) : 0;
      if ($postpone > 0) {
        $db->table('jobs')->where('id', (int) $row['id'])->update([
          'state'        => 'pending',
          'attempts'     => max(0, $attempts - 1),
          'available_at' => gmdate('Y-m-d H:i:s', $this->og->date->timestamp() + $postpone),
          'reserved_at'  => null,
          'result'       => $this->encode(['ok' => true, 'postponed' => $postpone] +
                              (isset($result['reason']) ? ['reason' => $result['reason']] : [])),
          'updated_at'   => $now,
        ]);
        return;
      }

      $db->table('jobs')->where('id', (int) $row['id'])->update([
        'state'      => 'done',
        'result'     => $this->encode(['ok' => true, 'result' => $result]),
        'updated_at' => $now,
      ]);
    } catch (\Throwable $e) {
      $max   = (int) $row['max_attempts'];
      $retry = $attempts < $max;
      $backoff = min(60 * (2 ** max(0, $attempts - 1)), 3600);

      $db->table('jobs')->where('id', (int) $row['id'])->update([
        'state'        => $retry ? 'pending' : 'failed',
        'available_at' => $retry ? gmdate('Y-m-d H:i:s', $this->og->date->timestamp() + $backoff) : $now,
        'result'       => $this->encode(['ok' => false, 'error' => $e->getMessage()]),
        'updated_at'   => $now,
      ]);

      $this->og->log->error('job falló', [
        'job_id'   => (int) $row['id'],
        'job'      => $row['job'],
        'attempts' => $attempts,
        'retry'    => $retry,
        'error'    => $e->getMessage(),
      ], self::LOG);
    }
  }

  public function purge(int $days = 7): int {
    $cutoff = gmdate('Y-m-d H:i:s', $this->og->date->timestamp() - $days * 86400);
    return $this->og->db()->table('jobs')
      ->where('plugin', $this->og->slug())
      ->whereIn('state', ['done', 'failed'])
      ->where('updated_at', '<', $cutoff)
      ->delete();
  }

  public function listFor(?int $userId = null, ?string $state = null, int $page = 1, int $perPage = 50): array {
    $q = $this->og->db()->table('jobs')->where('plugin', $this->og->slug());
    if ($userId !== null)                 { $q = $q->where('user_id', $userId); }
    if ($state !== null && $state !== '') { $q = $q->where('state', $state); }
    $r = $q->orderBy('id', 'DESC')->paginate(max(1, $page), min(200, max(1, $perPage)));
    $r['data'] = array_map([$this, 'expose'], $r['data']);
    return $r;
  }

  public function find(int $id, ?int $userId = null): ?array {
    $q = $this->og->db()->table('jobs')->where('plugin', $this->og->slug())->where('id', $id);
    if ($userId !== null) { $q = $q->where('user_id', $userId); }
    $row = $q->first();
    return $row ? $this->expose($row) : null;
  }

  public function retry(int $id, ?int $userId = null): bool {
    $now = $this->og->date->toMysql();
    $q   = $this->og->db()->table('jobs')
      ->where('plugin', $this->og->slug())->where('id', $id)->where('state', 'failed');
    if ($userId !== null) { $q = $q->where('user_id', $userId); }
    return $q->update([
      'state'        => 'pending',
      'attempts'     => 0,
      'available_at' => $now,
      'reserved_at'  => null,
      'result'       => null,
      'updated_at'   => $now,
    ]) > 0;
  }

  public function cancel(int $id, string $motivo = 'hecho_inline'): bool {
    $now = $this->og->date->toMysql();

    $ok = $this->og->db()->table('jobs')
      ->where('plugin', $this->og->slug())
      ->where('id', $id)
      ->where('state', 'pending')
      ->update([
        'state'      => 'done',
        'result'     => $this->encode(['skipped' => $motivo]),
        'updated_at' => $now,
      ]) > 0;

    if (!$ok) {
      $this->og->log->info('cancel: el job ya no estaba pendiente', [
        'job_id' => $id,
        'motivo' => $motivo,
      ], self::LOG);
    }

    return $ok;
  }

  private function expose(array $row): array {
    $row['payload'] = $this->decode($row['payload'] ?? null);
    $row['context'] = $this->decode($row['context'] ?? null);
    $row['result']  = $this->decode($row['result'] ?? null);
    return $row;
  }

  private function splitTarget(string $target): array {
    if (!str_contains($target, '@')) {
      return [$target, 'handle'];
    }
    [$ref, $method] = explode('@', $target, 2);
    return [trim($ref), trim($method)];
  }

  private function encode(mixed $value): ?string {
    if ($value === null || $value === []) {
      return null;
    }
    return json_encode($value, JSON_UNESCAPED_UNICODE);
  }

  private function decode(?string $json): array {
    if ($json === null || $json === '') {
      return [];
    }
    $out = json_decode($json, true);
    return is_array($out) ? $out : [];
  }
}

