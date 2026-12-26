<?php

defined('ABSPATH') || exit;

$tick = function ($req) use ($og) {
  $sent   = $req->header('X-Cron-Token') ?? (string) $req->query('token', '');
  $secret = (string) $og->config('cron.token', '');
  if ($secret === '' || !hash_equals($secret, (string) $sent)) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }

  $og->schedules->syncDeclared();

  $promoted = 0;
  $waiting  = 0;

  foreach ($og->schedules->due() as $row) {
    try {
      $occurrence = (string) $row['next_run_at'];

      [$decision, $reason] = $og->schedules->dependencyCheck($row);

      if ($decision === 'wait') {
        $og->schedules->markWaiting($row, (string) $reason);
        $waiting++;
        continue;
      }

      if ($reason !== null) {
        $og->log->warning('schedule corre sin esperar más a su dependencia: ' . $reason, [
          'code'       => $row['code'] ?? null,
          'depends_on' => $row['depends_on'] ?? null,
        ], ['layer' => 'framework', 'module' => 'cron']);
      }

      if (!$og->schedules->markQueued($row)) {
        continue;
      }

      $payload = $row['payload'] ? (json_decode((string) $row['payload'], true) ?: []) : [];
      $og->jobs->push((string) $row['target'], $payload, [
        'queue'     => (string) $row['queue'],
        'extension' => (string) $row['extension'],
        'unique'    => 'sched:' . (int) $row['id'] . ':' . $occurrence,
      ]);
      $promoted++;
    } catch (\Throwable $e) {
      $og->log->error('tick: fallo promoviendo schedule', [
        'schedule_id' => (int) $row['id'],
        'code'        => $row['code'] ?? null,
        'error'       => $e->getMessage(),
      ], ['layer' => 'framework', 'module' => 'cron']);
    }
  }

  $drained = $og->jobs->work((int) $og->config('cron.drain_budget', 25));

  return ['ok' => true, 'promoted' => $promoted, 'drained' => $drained]
    + ($waiting ? ['waiting' => $waiting] : []);
};

$router->get('/_og/cron', $tick);
$router->post('/_og/cron', $tick);
