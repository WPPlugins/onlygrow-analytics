<?php
namespace OnlyGrow\Middleware;

defined('ABSPATH') || exit;

use Og;
use OgRequest;
use OgResponse;
use OgMiddleware;
use OgAware;
use OgAwareTrait;

final class DevMiddleware implements OgMiddleware, OgAware {
  use OgAwareTrait;

  public function handle(OgRequest $req, string ...$params): ?OgResponse {
    $expected = (string) $this->og->config('dev.token', '');

    if ($expected === '') {
      return OgResponse::json(['error' => 'not_found'], 404);
    }

    $t        = $req->input('dev_token');
    $received = $req->header('x-dev-token') ?? (is_string($t) ? $t : null);

    if ($received === null || $received === ''
        || !hash_equals($expected, $received)) {
      return OgResponse::json([
        'error'   => 'dev_token_invalido',
        'message' => 'Falta o no coincide el dev-token (header X-Dev-Token).',
      ], 403);
    }

    return null;
  }
}

