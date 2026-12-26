<?php
namespace OnlyGrow\Middleware;

defined('ABSPATH') || exit;

use OgRequest;
use OgResponse;
use OgMiddleware;
use OgAware;
use OgAwareTrait;

final class JsonMiddleware implements OgMiddleware, OgAware {
  use OgAwareTrait;

  private const BODY_METHODS = ['POST', 'PUT', 'PATCH'];

  public function handle(OgRequest $req, string ...$params): ?OgResponse {
    if (!in_array($req->method(), self::BODY_METHODS, true)) {
      return null;
    }

    $type = $req->header('content-type') ?? '';
    if (stripos($type, 'application/json') !== false) {
      return null;
    }

    return OgResponse::json([
      'error'   => 'unsupported_media_type',
      'message' => $this->og->lang->get('middleware.json_required'),
    ], 415);
  }
}

