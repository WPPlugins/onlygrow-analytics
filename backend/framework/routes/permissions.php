<?php

defined('ABSPATH') || exit;

$router->get('/permissions', function ($req) use ($og) {
  return [
    'abilities' => $og->guard->catalog(),
    'roles'     => array_values($og->guard->roles()),
    'mine'      => $og->guard->effective(),
  ];
})->middleware(['auth', 'can:roles.manage']);

$router->put('/roles/{slug}', function ($req, $slug) use ($og) {
  $current = $og->guard->roles()[$slug] ?? null;
  return $og->pipe->from(['slug' => $slug, 'name' => $req->string('name'), 'abilities' => $req->input('abilities')])
    ->validate('slug', fn ($s) => (bool) preg_match('/^[a-z0-9][a-z0-9_-]{0,49}$/', $s), 'slug: solo a-z, 0-9, - y _ (máx. 50)')
    ->validate('abilities', fn ($a) => is_array($a) && !array_filter($a, fn ($x) => !is_string($x) || $x === ''),
      'abilities: debe ser una lista de permisos (texto)')
    ->validate('abilities', fn ($a) => !$og->guard->wouldLockOut($slug, $a),
      'abilities: es TU rol y te quitaría «roles.manage» — no podrías volver a entrar a deshacerlo')
    ->map('name', fn ($n) => $n !== '' ? $n : ($current['name'] ?? $slug))
    ->save(fn ($d) => $og->guard->saveRole($d['slug'], $d['name'], $d['abilities']))
    ->respond(fn ($role) => ['role' => $role]);
})->middleware(['auth', 'can:roles.manage', 'json']);

$router->delete('/roles/{slug}', function ($req, $slug) use ($og) {
  if (!$og->guard->roleExists($slug)) {
    return OgResponse::json(['error' => 'not_found', 'message' => $og->lang->get('core.not_found')], 404);
  }
  if ($og->guard->wouldLockOut($slug, $og->guard->factoryAbilities($slug))) {
    return OgResponse::json(['error' => 'validation',
      'errors' => ['es TU rol y te quitaría «roles.manage» — no podrías volver a entrar a deshacerlo']], 422);
  }
  $og->guard->deleteRole($slug);
  return ['ok' => true, 'role' => $og->guard->roles()[$slug] ?? null];
})->middleware(['auth', 'can:roles.manage']);
