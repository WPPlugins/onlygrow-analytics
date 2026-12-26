<?php

defined('ABSPATH') || exit;

$owner = fn () => $og->auth->isOperator() ? null : (int) $og->auth->id();

$router->get('/_og/jobs', function ($req) use ($og, $owner) {
  $state = trim((string) $req->query('state', '')) ?: null;
  return $og->jobs->listFor($owner(), $state, (int) $req->query('page', 1), (int) $req->query('per_page', 50));
})->middleware('auth');

$router->get('/_og/jobs/{id}', function ($req, $id) use ($og, $owner) {
  $job = $og->jobs->find((int) $id, $owner());
  return $job ?: OgResponse::json(['error' => 'no_encontrado'], 404);
})->middleware('auth');

$router->post('/_og/jobs/{id}/retry', function ($req, $id) use ($og, $owner) {
  return $og->jobs->retry((int) $id, $owner())
    ? ['ok' => true, 'message' => 'Re-encolado; correrá en el próximo tick del cron.']
    : OgResponse::json([
        'error'   => 'no_reintentable',
        'message' => 'No existe, no es tuyo, o no está en estado failed (solo un fallido se relanza).',
      ], 409);
})->middleware('auth');
