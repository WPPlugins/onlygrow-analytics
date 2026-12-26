<?php

defined('ABSPATH') || exit;

$router->get('/_og/ai/capabilities', function () use ($og) {
  $extra = (Og::isDev() && $og->auth->isOperator()) ? ['truncate' => [
    'path'    => 'POST /_og/ai/truncate',
    'body'    => '{"resource":"clients","dry_run":true} para verlo; luego {"resource":"clients","confirm":"clients"}',
    'note'    => 'Vacía la tabla del recurso y reinicia el autoincremental a 1. Ignora dueño y '
               . 'papelera, NO se deshace. Solo dev + operador.',
  ]] : [];

  return [
    'base' => 'Los "path" de los recursos son ABSOLUTOS desde la raíz del sitio (/clients), '
            . 'NO cuelgan de /_og/ai. Ese prefijo es solo para las rutas de esta sección. '
            . 'BIEN: GET /ad-platforms · MAL: GET /_og/ai/ad-platforms (404). '
            . 'Vale igual para las rutas hermanas que un recurso lista en su bloque "routes".',
    'resources' => $og->describe->catalog($og->router()->resources()),
    'how' => $extra + [
      'detail' => [
        'path' => 'GET /_og/ai/capabilities/{recurso}',
        'note' => 'Campos, obligatorios, valores válidos y reglas (min/max) de UN recurso. '
                . 'Pídelo antes de escribir: valida aquí en vez de comerte un 422.',
      ],
      'dry_run' => [
        'param'   => 'dry_run',
        'usage'   => '?dry_run=1 en la URL, o {"dry_run": true} en el cuerpo.',
        'applies' => 'POST, PUT y DELETE de los RECURSOS del catálogo (los que registra resource()). '
                   . 'Las rutas de ACCIÓN que un recurso lista en su bloque "routes" (importar, '
                   . 'sincronizar…) NO son parte del CRUD: si aceptan dry_run, cada una declara su '
                   . 'propia forma en su `about`. No des por hecho este contrato ahí.',
        'returns' => 'Escritura: {valid, preview, preview_token}. Borrado: {valid, target} y NO '
                   . 'ejecuta nada. Dentro de un lote, ambos llegan como "preview".',
        'confirm' => 'Reenvía {"preview_token": "..."} sin dry_run. Caduca en 10 min y se usa '
                   . 'una sola vez.',
      ],
      'batch' => [
        'path'    => 'POST /_og/ai/batch',
        'body'    => '{"operations":[{"method":"POST","path":"/users","body":{...}}, ...]}',
        'note'    => 'Vista previa de las N a la vez y UN solo token. Al confirmar corren en '
                   . 'UNA transacción: si una falla, no se guarda ninguna.',
        'limits'  => 'Máximo 100 operaciones. "path" NO admite query string (pon los flags en '
                   . 'el cuerpo). Si alguna operación no valida, no se entrega token.',
        'confirm' => 'Reenvía {"batch_token": "..."} para ejecutarlas.',
      ],
    ],
  ];
})->middleware('auth');

$router->get('/_og/ai/capabilities/{name}', function ($req, string $name) use ($og) {
  foreach ($og->router()->resources() as $entry) {
    if (trim((string) $entry['path'], '/') !== $name) {
      continue;
    }
    $detail = $og->describe->resource($entry);
    return $detail !== [] ? $detail : OgResponse::json([
      'error'   => 'recurso_no_descriptible',
      'message' => "El recurso '{$name}' existe pero su controller no se pudo resolver.",
    ], 500);
  }

  return OgResponse::json([
    'error'   => 'recurso_no_encontrado',
    'message' => "No existe el recurso '{$name}'. Pide GET /_og/ai/capabilities para el catálogo.",
  ], 404);
})->middleware('auth');

$router->post('/_og/ai/batch', function ($req) use ($og) {
  $ttl   = 600;
  $token = (string) $req->input('batch_token', '');

  if ($token !== '') {
    $saved = $og->cache->get("ai.batch.{$token}");
    if (!is_array($saved) || (int) ($saved['user'] ?? 0) !== (int) $og->auth->id()) {
      return OgResponse::json([
        'error'   => 'batch_token_invalido',
        'message' => 'El lote no existe, caducó (10 min) o es de otro usuario. Pide la vista previa otra vez.',
      ], 422);
    }
    $og->cache->forget("ai.batch.{$token}");

    $results = [];
    try {
      $og->db()->transaction(function () use ($og, $req, $saved, &$results) {
        foreach ((array) $saved['operations'] as $i => $op) {
          $sub = OgRequest::internal((string) $op['method'], (string) $op['path'], (array) $op['body'], $req);
          $res = $og->router()->handle($sub);
          $results[] = ['index' => $i, 'status' => $res->getStatus(), 'body' => $res->getBody()];

          if ($res->getStatus() >= 400) {
            throw new RuntimeException("La operación {$i} falló con status " . $res->getStatus()); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
          }
        }
      });
    } catch (\Throwable $e) {
      $og->log->error('lote revertido', ['error' => $e->getMessage(), 'hechas' => count($results)],
        ['layer' => 'framework', 'module' => 'ai.batch']);
      return OgResponse::json([
        'error'      => 'lote_revertido',
        'message'    => $e->getMessage() . ' — no se guardó NADA (transacción revertida).',
        'results'    => $results,
      ], 422);
    }

    $og->log->info('lote ejecutado', ['operaciones' => count($results)],
      ['layer' => 'framework', 'module' => 'ai.batch']);
    return ['ok' => true, 'executed' => count($results), 'results' => $results];
  }

  $ops = (array) $req->input('operations', []);
  if ($ops === []) {
    return OgResponse::json([
      'error'   => 'sin_operaciones',
      'message' => 'Manda {"operations":[{"method":"POST","path":"/users","body":{…}}, …]}.',
    ], 400);
  }
  if (count($ops) > 100) {
    return OgResponse::json([
      'error'   => 'lote_demasiado_grande',
      'message' => 'Máximo 100 operaciones por lote (son ' . count($ops) . ').',
    ], 400);
  }

  $results = [];
  $valid   = true;
  $clean   = [];

  $isResource = function (string $path) use ($og): bool {
    $path = '/' . trim(strtok($path, '?'), '/');
    foreach ($og->router()->resources() as $r) {
      $base = rtrim((string) $r['path'], '/');
      if ($path === $base || str_starts_with($path, $base . '/')) {
        return true;
      }
    }
    return false;
  };

  $opErrors = function ($out, int $status, string $method, string $path): array {
    if (is_array($out)) {
      if (!empty($out['errors']) && is_array($out['errors'])) {
        return $out['errors'];
      }
      foreach (['message', 'error'] as $k) {
        if (!empty($out[$k]) && is_string($out[$k])) {
          return [$out[$k]];
        }
      }
    }
    return ["{$method} {$path} respondió {$status} sin un mensaje reconocible."];
  };

  foreach ($ops as $i => $op) {
    $method = strtoupper((string) ($op['method'] ?? 'POST'));
    $path   = (string) ($op['path'] ?? '');
    $body   = (array) ($op['body'] ?? []);
    if ($path === '') {
      $results[] = ['index' => $i, 'status' => 400, 'valid' => false, 'errors' => ['Falta "path".']];
      $valid = false;
      continue;
    }
    if (!$isResource($path)) {
      $results[] = ['index' => $i, 'status' => 400, 'valid' => false, 'errors' => [
        "El lote solo opera sobre recursos del catálogo, y '{$path}' no es uno. "
        . 'Míralos en GET /_og/ai/capabilities. Una ruta suelta no soporta la vista previa: '
        . 'ejecutarla aquí escribiría de verdad. Llámala directamente si es lo que quieres.',
      ]];
      $valid = false;
      continue;
    }
    if (str_contains($path, '?')) {
      $results[] = ['index' => $i, 'status' => 400, 'valid' => false, 'errors' => [
        'El "path" no admite query string (' . $path . '). Pon los parámetros dentro de "body".',
      ]];
      $valid = false;
      continue;
    }

    $sub = OgRequest::internal($method, $path, $body + ['dry_run' => true], $req);
    $res = $og->router()->handle($sub);
    $out = $res->getBody();

    $ok        = $res->getStatus() < 400 && is_array($out) && !empty($out['valid']);
    $valid     = $valid && $ok;
    $results[] = ['index' => $i, 'status' => $res->getStatus(), 'valid' => $ok]
               + ($ok ? ['preview' => $out['preview'] ?? $out['target'] ?? null]
                      : ['errors' => $opErrors($out, $res->getStatus(), $method, $path)]);

    $clean[] = ['method' => $method, 'path' => $path, 'body' => $body];
  }

  if (!$valid) {
    return OgResponse::json([
      'valid'   => false,
      'message' => 'Alguna operación no pasa la validación. Nada se guardó y no hay token.',
      'results' => $results,
    ], 422);
  }

  $token = 'bt_' . bin2hex(random_bytes(16));
  $og->cache->set("ai.batch.{$token}", [
    'user'       => (int) $og->auth->id(),
    'operations' => $clean,
  ], $ttl);

  return [
    'valid'       => true,
    'operations'  => count($clean),
    'results'     => $results,
    'batch_token' => $token,
    'expires_in'  => $ttl,
    'confirm'     => 'Reenvía {"batch_token": "…"} para ejecutar las ' . count($clean) . ' en una transacción.',
  ];
})->middleware('auth');
