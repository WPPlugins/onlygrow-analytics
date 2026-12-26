<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class GuardHelper implements OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework', 'module' => 'guard'];

  private ?array $declared = null;

  private ?array $current = null;

  public function allows(string $ability): bool {
    return self::granted($ability, $this->abilities(), $this->denied());
  }

  public function denies(string $ability): bool {
    return !$this->allows($ability);
  }

  public function any(array $abilities): bool {
    foreach ($abilities as $a) {
      if ($this->allows((string) $a)) {
        return true;
      }
    }
    return false;
  }

  public function all(array $abilities): bool {
    foreach ($abilities as $a) {
      if ($this->denies((string) $a)) {
        return false;
      }
    }
    return true;
  }

  public function abilities(): array {
    if ($this->current !== null) {
      return $this->current;
    }
    if ($this->og->auth->isOperator()) {
      return $this->current = ['*'];
    }
    $user = $this->og->auth->user();
    return $this->current = is_array($user) ? $this->abilitiesFor($user) : [];
  }

  public function abilitiesFor(array $user): array {
    if (!empty($user['dev'])) {
      return ['*'];
    }
    $perms = (array) ($user['config']['permissions'] ?? []);
    $set   = array_merge($this->roleAbilities((string) ($user['role'] ?? 'user')), (array) ($perms['allow'] ?? []));
    return array_values(array_unique(array_map('strval', $set)));
  }

  public function denied(): array {
    if ($this->og->auth->isOperator()) {
      return [];
    }
    $user = $this->og->auth->user();
    return is_array($user) ? $this->deniedFor($user) : [];
  }

  public function deniedFor(array $user): array {
    return array_values(array_map('strval', (array) ($user['config']['permissions']['deny'] ?? [])));
  }

  public function effective(?array $user = null): array {
    [$grants, $denies] = $user === null
      ? [$this->abilities(), $this->denied()]
      : [$this->abilitiesFor($user), $this->deniedFor($user)];
    return array_values(array_filter(array_keys($this->catalog()), fn($a) => self::granted($a, $grants, $denies)));
  }

  public static function granted(string $ability, array $grants, array $denies = []): bool {
    foreach ($denies as $d) {
      if (self::matches((string) $d, $ability)) {
        return false;
      }
    }
    foreach ($grants as $g) {
      if (self::matches((string) $g, $ability)) {
        return true;
      }
    }
    return false;
  }

  private static function matches(string $pattern, string $ability): bool {
    if ($pattern === '*' || $pattern === $ability) {
      return true;
    }
    return str_ends_with($pattern, '.*') && str_starts_with($ability, substr($pattern, 0, -1));
  }

  public function catalog(): array {
    return $this->declared()['abilities'];
  }

  public function disabledModes(): array {
    return array_keys(array_filter($this->catalog(), fn($a) => $a['mode'] === 'disable'));
  }

  public function roles(): array {
    $out = [];
    foreach ($this->declared()['roles'] as $slug => $r) {
      $out[$slug] = ['slug' => $slug, 'name' => $r['name'], 'abilities' => $r['abilities'], 'system' => true, 'edited' => false];
    }
    foreach ($this->storedRoles() as $slug => $r) {
      $out[$slug] = ['slug' => $slug, 'name' => $r['name'], 'abilities' => $r['abilities'],
                     'system' => isset($out[$slug]), 'edited' => true];
    }
    return $out;
  }

  public function roleExists(string $slug): bool {
    return isset($this->roles()[$slug]);
  }

  public function roleAbilities(string $slug): array {
    return $this->roles()[$slug]['abilities'] ?? [];
  }

  public function saveRole(string $slug, string $name, array $abilities): array {
    $abilities = array_values(array_unique(array_filter(array_map('strval', $abilities), fn($a) => $a !== '')));
    $db  = $this->og->db();
    $now = $this->og->date->now()->toMysql();
    $row = ['plugin' => $this->og->slug(), 'slug' => $slug, 'name' => $name,
            'abilities' => json_encode($abilities, JSON_UNESCAPED_UNICODE)];
    $exists = $db->table('roles')->where('plugin', $this->og->slug())->where('slug', $slug)->first();
    $exists
      ? $db->table('roles')->where('id', (int) $exists['id'])->update($row + ['updated_at' => $now])
      : $db->table('roles')->insert($row + ['created_at' => $now]);
    $this->forgetCache();
    $this->og->log->info('rol guardado', ['role' => $slug, 'abilities' => $abilities], self::LOG);
    return $this->roles()[$slug];
  }

  public function factoryAbilities(string $slug): array {
    return $this->declared()['roles'][$slug]['abilities'] ?? [];
  }

  public function wouldLockOut(string $slug, array $abilities): bool {
    if ($this->og->auth->isOperator()) {
      return false;
    }
    $user = $this->og->auth->user();
    if (!is_array($user) || !empty($user['dev']) || (string) ($user['role'] ?? '') !== $slug) {
      return false;
    }
    $perms = (array) ($user['config']['permissions'] ?? []);
    return !self::granted('roles.manage', array_merge($abilities, (array) ($perms['allow'] ?? [])), (array) ($perms['deny'] ?? []));
  }

  public function deleteRole(string $slug): bool {
    $n = $this->og->db()->table('roles')->where('plugin', $this->og->slug())->where('slug', $slug)->delete();
    $this->forgetCache();
    $this->og->log->info('rol borrado', ['role' => $slug, 'rows' => $n], self::LOG);
    return $n > 0;
  }

  private function storedRoles(): array {
    return (array) $this->og->cache->remember($this->cacheKey(), function () {
      $out = [];
      foreach ($this->og->db()->table('roles')->where('plugin', $this->og->slug())->get() as $r) {
        $out[(string) $r['slug']] = [
          'name'      => (string) $r['name'],
          'abilities' => array_values((array) (json_decode((string) $r['abilities'], true) ?: [])),
        ];
      }
      return $out;
    }, 3600);
  }

  private function forgetCache(): void {
    $this->og->cache->forget($this->cacheKey());
    $this->current = null;
  }

  private function cacheKey(): string {
    return 'guard.roles';
  }

  private function declared(): array {
    if ($this->declared !== null) {
      return $this->declared;
    }
    $sources = [
      ['file' => Og::framework('permissions.php'),        'ext' => ''],
      ['file' => $this->og->middleDir('permissions.php'), 'ext' => ''],
    ];
    foreach ($this->og->activeExtensions() as $ext) {
      $sources[] = ['file' => $this->og->appDir("extensions/{$ext}/permissions.php"), 'ext' => $ext];
    }

    $abilities = [];
    $roles = [];
    foreach ($sources as $src) {
      if (!is_file($src['file'])) {
        continue;
      }
      $decl = (array) require $src['file'];
      foreach ((array) ($decl['abilities'] ?? []) as $key => $spec) {
        $spec = is_array($spec) ? $spec : ['label' => (string) $spec];
        $abilities[(string) $key] = [
          'label'     => (string) ($spec['label'] ?? $key),
          'group'     => (string) ($spec['group'] ?? ($src['ext'] !== '' ? $src['ext'] : 'Sistema')),
          'kind'      => in_array($spec['kind'] ?? '', ['view', 'action', 'ui'], true) ? $spec['kind'] : 'action',
          'view'      => isset($spec['view']) ? (string) $spec['view'] : null,
          'mode'      => ($spec['mode'] ?? 'hide') === 'disable' ? 'disable' : 'hide',
          'extension' => $src['ext'],
        ];
      }
      foreach ((array) ($decl['roles'] ?? []) as $slug => $spec) {
        $list = array_is_list((array) $spec) ? (array) $spec : (array) ($spec['abilities'] ?? []);
        $name = is_array($spec) && !array_is_list($spec) ? (string) ($spec['name'] ?? $slug) : null;
        $roles[$slug] = [
          'name'      => $name ?? ($roles[$slug]['name'] ?? (string) $slug),
          'abilities' => array_values(array_unique(array_merge($roles[$slug]['abilities'] ?? [], array_map('strval', $list)))),
        ];
      }
    }
    return $this->declared = ['abilities' => $abilities, 'roles' => $roles];
  }
}

