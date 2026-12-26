<?php
namespace OnlyGrow\Middleware;

defined('ABSPATH') || exit;

use OgRequest;
use OgResponse;
use OgMiddleware;
use OgAware;
use OgAwareTrait;

final class SignedMiddleware implements OgMiddleware, OgAware {
  use OgAwareTrait;

  public function handle(OgRequest $req, string ...$params): ?OgResponse {
    if ($this->og->url->hasValidSignature($req)) {
      return null;
    }
    $this->og->log->warning('enlace firmado inválido o caducado', [
      'path' => $req->path(), 'ip' => $req->ip(),
    ], ['layer' => 'framework', 'module' => 'signed']);
    return OgResponse::json([
      'error'   => 'invalid_signature',
      'message' => $this->og->lang->get('middleware.invalid_signature'),
    ], 403);
  }
}

