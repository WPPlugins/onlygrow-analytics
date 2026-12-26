<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class AuthHelper implements OgAware {
  use OgAwareTrait;

  public function id(): ?int {
    if (Og::isWordPress()) {
      $id = (int) get_current_user_id();
      return $id > 0 ? $id : null;
    }
    $id = (int) $this->og->cache->ram()->get('auth.user_id');
    return $id > 0 ? $id : null;
  }

  public function sessionKey(string $token): string {
    $hash = hash('sha256', $token);
    return preg_match('/^(\d+)\./', $token, $m) ? $this->userSessions((int) $m[1]) . $hash : 'sess.' . $hash;
  }

  public function issueToken(int $userId): string {
    return $userId . '.' . $this->og->str->random(48);
  }

  public function userSessions(int $userId): string {
    return "sess.u{$userId}.";
  }

  public function check(): bool {
    return $this->id() !== null;
  }

  public function isOperator(): bool {
    $expected = (string) $this->og->config('dev.token', '');
    if ($expected === '') {
      return false;
    }
    $req      = $this->og->request();
    $body     = $req->input('dev_token');
    $received = $req->header('x-dev-token') ?? (is_string($body) ? $body : null);

    return is_string($received) && $received !== '' && hash_equals($expected, $received);
  }

  public function ownerId(): int {
    $id = $this->id();
    if ($id === null) {
      throw new \RuntimeException('AuthHelper::ownerId(): sin usuario actual. ¿Falta el middleware auth en la ruta?');
    }
    return $this->actingAs() ?? $id;
  }

  public function actingAs(): ?int {
    $req = $this->og->request();
    $raw = $req->query('as_user') ?? $req->input('as_user');
    if ($raw === null || $raw === '') {
      return null;
    }

    if (!$this->isOperator()) {
      $this->og->log->warning('as_user ignorado: quien pide no es operador', [
        'ref' => (string) $raw, 'actor' => (int) $this->id(),
      ], ['module' => 'auth']);
      return null;
    }

    $target = $this->resolveUserRef($raw);
    if ($target === null) {
      $this->og->log->warning('as_user no resuelto: referencia de usuario desconocida o ambigua', [
        'ref' => (string) $raw, 'actor' => (int) $this->id(),
      ], ['module' => 'auth']);
      return null;
    }

    $this->og->log->info('operando como otro usuario', [
      'target' => $target, 'actor' => (int) $this->id(),
    ], ['module' => 'auth']);

    return $target;
  }

  private function resolveUserRef($raw): ?int {
    if (is_numeric($raw)) {
      return (int) $raw > 0 ? (int) $raw : null;
    }
    $ref = trim((string) $raw);
    if ($ref === '') {
      return null;
    }
    try {
      $M = $this->og->loadModel('user');
      $byEmail = $M::query()->where('email', $ref)->first();
      if ($byEmail !== null) {
        return (int) $byEmail['id'];
      }
      $byName = $M::query()->where('name', $ref)->get();
      return count($byName) === 1 ? (int) $byName[0]['id'] : null;
    } catch (\Throwable $e) {
      $this->og->log->warning('as_user: no se pudo resolver la referencia contra el modelo user', [
        'ref' => $ref, 'error' => $e->getMessage(),
      ], ['module' => 'auth']);
      return null;
    }
  }

  public function guest(): bool {
    return $this->id() === null;
  }

  public function user(): ?array {
    if (Og::isWordPress()) {
      $u = wp_get_current_user();
      return ($u && (int) $u->ID > 0) ? [
        'id'    => (int) $u->ID,
        'user'  => $u->user_login,
        'email' => $u->user_email,
        'roles' => $u->roles,
      ] : null;
    }
    $u = $this->og->cache->ram()->get('auth.user');
    return is_array($u) ? $u : null;
  }

  public function token(): ?string {
    if (Og::isWordPress()) {
      return null;
    }
    $t = $this->og->cache->ram()->get('auth.token');
    return is_string($t) ? $t : null;
  }
}

