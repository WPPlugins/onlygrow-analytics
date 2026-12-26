<?php
namespace OnlyGrow\Middleware;

defined('ABSPATH') || exit;

use OgRequest;
use OgResponse;
use OgMiddleware;
use OgAware;
use OgAwareTrait;

final class ThrottleMiddleware implements OgMiddleware, OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework', 'module' => 'throttle'];

  public function handle(OgRequest $req, string ...$params): ?OgResponse {
    $max     = max(1, (int) ($params[0] ?? 60));
    $minutes = max(1, (int) ($params[1] ?? 1));

    $userId = $this->og->auth->id();
    $who    = $userId !== null ? "u{$userId}" : 'ip' . $req->ip();
    $key    = 'mw:' . $req->method() . ' ' . $req->path() . '|' . $who;

    $wait = $this->og->throttle->hit($key, $max, $minutes * 60);
    if ($wait === 0) {
      return null;
    }

    $this->og->log->warning('rate limit excedido', [
      'who' => $who, 'path' => $req->path(), 'max' => $max, 'minutes' => $minutes, 'retry_after' => $wait,
    ], self::LOG);

    return OgResponse::json([
      'error'       => 'too_many_requests',
      'message'     => $this->og->lang->get('middleware.too_many_requests', ['seconds' => $wait]),
      'retry_after' => $wait,
    ], 429)
      ->header('Retry-After', (string) $wait)
      ->header('X-RateLimit-Limit', (string) $max)
      ->header('X-RateLimit-Remaining', '0');
  }
}

