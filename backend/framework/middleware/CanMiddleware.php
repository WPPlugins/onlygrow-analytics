<?php
namespace OnlyGrow\Middleware;

defined('ABSPATH') || exit;

use OgRequest;
use OgResponse;
use OgMiddleware;
use OgAware;
use OgAwareTrait;

final class CanMiddleware implements OgMiddleware, OgAware {
  use OgAwareTrait;

  public function handle(OgRequest $req, string ...$params): ?OgResponse {
    $abilities = array_values(array_filter(explode('|', implode(',', $params))));
    if ($abilities === [] || $this->og->guard->any($abilities)) {
      return null;
    }
    $this->og->log->warning('permiso denegado', [
      'abilities' => $abilities, 'user_id' => $this->og->auth->id(), 'path' => $req->method() . ' ' . $req->path(),
    ], ['layer' => 'framework', 'module' => 'guard']);
    return OgResponse::json([
      'error'   => 'forbidden',
      'message' => $this->og->lang->get('middleware.forbidden'),
      'ability' => count($abilities) === 1 ? $abilities[0] : $abilities,
    ], 403);
  }
}

