<?php

defined('ABSPATH') || exit;

$router->get('/_og/schedules', function ($req) use ($og) {
  $page = $og->schedules->listFor([
    'q'         => $req->query('q'),
    'scope'     => $req->query('scope'),
    'within'    => $req->query('within'),
    'extension' => $req->query('extension'),
    'enabled'   => $req->query('enabled'),
    'page'      => $req->query('page'),
    'per_page'  => $req->query('per_page'),
  ]);
  return $page + [
    'meta' => [
      'catalog'    => $og->schedules->catalog(),
      'cron_token' => (string) $og->config('cron.token', ''),
      'extensions' => $og->schedules->extensions(),
    ],
  ];
})->middleware('auth');

$router->get('/_og/schedules/catalog', fn () => ['catalog' => $og->schedules->catalog()])->middleware('auth');

$router->post('/_og/schedules', function ($req) use ($og) {
  $cron = trim((string) $req->input('cron', ''));
  if (!$og->cron->isValid($cron)) {
    return OgResponse::json(['error' => 'cron_invalido', 'message' => 'La expresión cron no es válida (5 campos).'], 422);
  }
  if (trim((string) $req->input('target', '')) === '') {
    return OgResponse::json(['error' => 'target_requerido', 'message' => 'Indica el target (ext:handler@metodo).'], 422);
  }

  $id = $og->schedules->create([
    'title'       => $req->input('title'),
    'description' => $req->input('description'),
    'target'      => $req->input('target'),
    'cron'        => $cron,
    'queue'       => $req->input('queue', 'default'),
    'payload'     => $req->input('payload'),
    'enabled'     => $req->input('enabled', 1),
    'run_once'    => $req->input('run_once', 0),
    'extension'   => $req->input('extension', ''),
  ]);
  return ['id' => $id];
})->middleware('auth');

$router->put('/_og/schedules/{id}', function ($req, $id) use ($og) {
  if (($cron = $req->input('cron')) !== null && !$og->cron->isValid(trim((string) $cron))) {
    return OgResponse::json(['error' => 'cron_invalido', 'message' => 'La expresión cron no es válida (5 campos).'], 422);
  }
  $ok = $og->schedules->update((int) $id, $req->input());
  return $ok ? ['ok' => true] : OgResponse::json(['error' => 'no_encontrado'], 404);
})->middleware('auth');

$router->delete('/_og/schedules/{id}', function ($req, $id) use ($og) {
  $ok = $og->schedules->remove((int) $id);
  return $ok
    ? ['ok' => true]
    : OgResponse::json(['error' => 'no_borrable', 'message' => 'No existe o es declarada (desactívala en vez de borrarla).'], 409);
})->middleware('auth');

$router->post('/_og/schedules/{id}/run', function ($req, $id) use ($og) {
  $ok = $og->schedules->runNow((int) $id);
  return $ok ? ['ok' => true] : OgResponse::json(['error' => 'no_encontrado'], 404);
})->middleware('auth');
