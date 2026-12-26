<?php
namespace OnlyGrow\Middleware;

defined('ABSPATH') || exit;

use Og;
use OgRequest;
use OgResponse;
use OgMiddleware;
use OgAware;
use OgAwareTrait;

final class AuthMiddleware implements OgMiddleware, OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework', 'module' => 'auth'];

  public function handle(OgRequest $req, string ...$params): ?OgResponse {
    $token = $req->bearerToken();

    if ($token === null) {
      return $this->deny('token_missing', 'auth.token.missing');
    }

    $devToken = $this->og->config('auth.dev_token');
    if ($devToken !== null && $devToken !== '' && Og::isDev()
        && hash_equals((string) $devToken, $token)) {
      $this->grantDev($token);
      return null;
    }

    $store   = (string) $this->og->config('auth.store', 'sessions');
    $disk    = $this->og->cache->disk($store);
    $session = $disk->get($this->og->auth->sessionKey($token));

    if (!is_array($session) && is_array($legacy = $disk->get($token))) {
      $disk->set($this->og->auth->sessionKey($token), $legacy, (int) $this->og->config('auth.ttl', 604800));
      $disk->forget($token);
      $session = $legacy;
      $this->og->log->info('sesión antigua movida a su huella', ['user_id' => $legacy['user_id'] ?? null], self::LOG);
    }

    if (!is_array($session)) {
      $this->og->log->warning('auth: token inválido o expirado', [
        'ip' => $req->ip(), 'path' => $req->path(),
      ], self::LOG);
      return $this->deny('token_invalid', 'auth.token.invalid');
    }

    if ((int) ($session['user']['status'] ?? 1) !== 1) {
      $this->og->log->warning('auth: sesión de una cuenta desactivada', ['user_id' => $session['user_id'] ?? null], self::LOG);
      return $this->deny('account_disabled', 'auth.token.disabled');
    }

    $ram = $this->og->cache->ram();
    $ram->set('auth.user', $session['user'] ?? $session);
    $ram->set('auth.user_id', $session['user_id'] ?? $session['id'] ?? null);
    $ram->set('auth.token', $token);

    return null;
  }

  private function grantDev(string $token): void {
    $userId = $this->og->config('auth.dev_user_id');
    $ram = $this->og->cache->ram();
    $ram->set('auth.user', ['id' => $userId, 'dev' => true]);
    $ram->set('auth.user_id', $userId);
    $ram->set('auth.token', $token);
    $this->og->log->warning('auth: dev-token bypass (solo dev)', [
      'user_id' => $userId,
    ], self::LOG);
  }

  private function deny(string $error, string $key): OgResponse {
    $auth = [
      'scheme'   => 'Bearer',
      'header'   => 'Authorization: Bearer {token}',
      'login'    => 'POST /auth/login {email, password}',
      'register' => $this->og->config('auth.register')
        ? 'POST /auth/register {name, email, password}'
        : 'Cerrado en este proyecto (auth.register): las cuentas las crea quien tenga users.create por POST /users.',
    ];
    if (Og::isDev()) {
      $auth['dev_bypass'] = 'Solo en dev: Authorization: Bearer {auth.dev_token}, el valor de '
                          . "'dev_token' en app/config/auth.php. Pasa sin sesión ni login.";
    }

    return OgResponse::json([
      'error'   => $error,
      'message' => $this->og->lang->get($key),
      'auth'    => $auth,
    ], 401)->header('WWW-Authenticate', 'Bearer');
  }
}

