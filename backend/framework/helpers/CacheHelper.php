<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class CacheHelper implements OgAware {
  use OgAwareTrait;

  private array $disks = [];
  private ?RamCacheStore     $ram     = null;
  private ?SessionCacheStore $session = null;

  public function file(): FileCacheStore {
    return $this->disk('cache');
  }

  public function disk(string $subdir): FileCacheStore {
    return $this->disks[$subdir] ??= new FileCacheStore($this->og, $this->og->config('cache'), $subdir);
  }

  public function ram(): RamCacheStore {
    return $this->ram ??= new RamCacheStore();
  }

  public function session(): SessionCacheStore {
    return $this->session ??= new SessionCacheStore($this->og);
  }

  public function get(string $key, mixed $default = null): mixed        { return $this->file()->get($key, $default); }
  public function set(string $key, mixed $value, ?int $ttl = null): bool { return $this->file()->set($key, $value, $ttl); }
  public function has(string $key): bool                                 { return $this->file()->has($key); }
  public function forget(string $key): bool                              { return $this->file()->forget($key); }
  public function pull(string $key, mixed $default = null): mixed        { return $this->file()->pull($key, $default); }
  public function remember(string $key, callable $cb, ?int $ttl = null): mixed { return $this->file()->remember($key, $cb, $ttl); }
  public function forgetPattern(string $prefix): int                     { return $this->file()->forgetPattern($prefix); }
  public function flush(): bool                                          { return $this->file()->flush(); }
  public function cleanup(): int                                         { return $this->file()->cleanup(); }
}

abstract class CacheStore {

  abstract protected function read(string $key): array;

  abstract public function set(string $key, mixed $value, ?int $ttl = null): bool;

  abstract public function forget(string $key): bool;

  abstract public function flush(): bool;

  public function get(string $key, mixed $default = null): mixed {
    [$hit, $value] = $this->read($key);
    return $hit ? $value : $default;
  }

  public function has(string $key): bool {
    return $this->read($key)[0];
  }

  public function pull(string $key, mixed $default = null): mixed {
    [$hit, $value] = $this->read($key);
    if (!$hit) {
      return $default;
    }
    $this->forget($key);
    return $value;
  }

  public function update(string $key, callable $fn, ?int $ttl = null): mixed {
    [$hit, $value] = $this->read($key);
    $new = $fn($hit ? $value : null);
    $this->set($key, $new, $ttl);
    return $new;
  }

  public function increment(string $key, int $by = 1, ?int $ttl = null): int {
    return $this->update($key, fn($v) => (int) $v + $by, $ttl);
  }

  public function remember(string $key, callable $callback, ?int $ttl = null): mixed {
    [$hit, $value] = $this->read($key);
    if ($hit) {
      return $value;
    }
    $value = $callback();
    $this->set($key, $value, $ttl);
    return $value;
  }

  protected function sanitize(string $key): string {
    return preg_replace('/[^a-z0-9.\-_]/i', '_', $key);
  }

  protected function expiresAt(?int $ttl, int $default): int {
    $ttl ??= $default;
    return $ttl <= 0 ? 0 : time() + $ttl;
  }
}

final class FileCacheStore extends CacheStore {

  public function __construct(
    private readonly Og $og,
    private readonly array $cfg,
    private readonly string $subdir = 'cache',
  ) {}

  private function dir(): string {
    return $this->og->storage($this->subdir);
  }

  private function path(string $key): string {
    $safe = substr($this->sanitize($key), 0, 100);
    $hash = substr(sha1($key), 0, 10);
    return $this->dir() . "/{$safe}.{$hash}.{$this->cfg['ext']}";
  }

  protected function read(string $key): array {
    $data = $this->og->file->readJson($this->path($key));

    if (!is_array($data) || !array_key_exists('value', $data)) {
      return [false, null];
    }
    if (($data['expires_at'] ?? 0) !== 0 && $data['expires_at'] < time()) {
      $this->forget($key);
      return [false, null];
    }
    return [true, $data['value']];
  }

  public function set(string $key, mixed $value, ?int $ttl = null): bool {
    return $this->og->file->writeJson($this->path($key), [
      'key'        => $key,
      'value'      => $value,
      'created_at' => time(),
      'expires_at' => $this->expiresAt($ttl, (int) $this->cfg['ttl']),
    ]);
  }

  public function forget(string $key): bool {
    return $this->og->file->delete($this->path($key));
  }

  public function forgetPattern(string $prefix): int {
    $safe = substr($this->sanitize($prefix), 0, 100);
    return $this->og->file->deletePattern($this->dir() . "/{$safe}*.{$this->cfg['ext']}");
  }

  public function flush(): bool {
    $this->og->file->deletePattern($this->dir() . "/*.{$this->cfg['ext']}");
    return true;
  }

  public function update(string $key, callable $fn, ?int $ttl = null): mixed {
    $dir = $this->dir();
    if (!is_dir($dir)) {
      wp_mkdir_p($dir);
    }
    $lock = @fopen($dir . '/.update.lock', 'c'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- lock file for flock(); WP_Filesystem has no file locking.
    if ($lock === false) {
      $this->og->log->warning('cache update() sin candado: no se pudo abrir .update.lock', ['dir' => $dir], ['layer' => 'framework', 'module' => 'cache']);
      return parent::update($key, $fn, $ttl);
    }
    try {
      flock($lock, LOCK_EX);
      return parent::update($key, $fn, $ttl);
    } finally {
      flock($lock, LOCK_UN);
      fclose($lock); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- releasing the flock() lock handle.
    }
  }

  public function cleanup(): int {
    $now = time();
    $n = 0;
    foreach (glob($this->dir() . "/*.{$this->cfg['ext']}") ?: [] as $file) {
      $data = $this->og->file->readJson($file);
      $expired = !is_array($data) || (($data['expires_at'] ?? 0) !== 0 && $data['expires_at'] < $now);
      if ($expired && wp_delete_file($file)) {
        $n++;
      }
    }
    return $n;
  }

  public function all(string $prefix = ''): array {
    $now  = time();
    $out  = [];
    $safe = substr($this->sanitize($prefix), 0, 100);
    foreach (glob($this->dir() . "/{$safe}*.{$this->cfg['ext']}") ?: [] as $file) {
      $data = $this->og->file->readJson($file);
      if (!is_array($data) || !isset($data['key']) || !array_key_exists('value', $data)) {
        continue;
      }
      if (($data['expires_at'] ?? 0) !== 0 && $data['expires_at'] < $now) {
        continue;
      }
      $out[$data['key']] = $data['value'];
    }
    return $out;
  }

  public function stats(): array {
    $now = time();
    $total = $active = $expired = 0;
    $bytes = 0;
    foreach (glob($this->dir() . "/*.{$this->cfg['ext']}") ?: [] as $file) {
      $total++;
      $bytes += (int) @filesize($file);
      $data = $this->og->file->readJson($file);
      $isExpired = !is_array($data) || (($data['expires_at'] ?? 0) !== 0 && $data['expires_at'] < $now);
      $isExpired ? $expired++ : $active++;
    }
    return ['total' => $total, 'active' => $active, 'expired' => $expired, 'size_kb' => round($bytes / 1024, 2)];
  }
}

final class RamCacheStore extends CacheStore {

  private array $data = [];

  protected function read(string $key): array {
    if (!isset($this->data[$key])) {
      return [false, null];
    }
    [$value, $expires] = $this->data[$key];
    if ($expires !== 0 && $expires < time()) {
      unset($this->data[$key]);
      return [false, null];
    }
    return [true, $value];
  }

  public function set(string $key, mixed $value, ?int $ttl = null): bool {
    $this->data[$key] = [$value, $this->expiresAt($ttl, 0)];
    return true;
  }

  public function forget(string $key): bool {
    unset($this->data[$key]);
    return true;
  }

  public function flush(): bool {
    $this->data = [];
    return true;
  }
}

final class SessionCacheStore extends CacheStore {

  public function __construct(
    private readonly Og $og,
  ) {}

  private function start(): bool {
    if (session_status() === PHP_SESSION_ACTIVE) {
      return true;
    }
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
      return @session_start();
    }
    return false;
  }

  private function &bucket(): array {
    $slug = $this->og->slug();
    if (!isset($_SESSION['og_cache'][$slug]) || !is_array($_SESSION['og_cache'][$slug])) {
      $_SESSION['og_cache'][$slug] = [];
    }
    return $_SESSION['og_cache'][$slug]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- our own cache entries, written by this store; not user input.
  }

  protected function read(string $key): array {
    if (!$this->start()) {
      return [false, null];
    }
    $bucket = $this->bucket();
    if (!isset($bucket[$key])) {
      return [false, null];
    }
    [$value, $expires] = $bucket[$key];
    if ($expires !== 0 && $expires < time()) {
      $this->forget($key);
      return [false, null];
    }
    return [true, $value];
  }

  public function set(string $key, mixed $value, ?int $ttl = null): bool {
    if (!$this->start()) {
      return false;
    }
    $bucket = &$this->bucket();
    $bucket[$key] = [$value, $this->expiresAt($ttl, 0)];
    return true;
  }

  public function forget(string $key): bool {
    if (!$this->start()) {
      return false;
    }
    $bucket = &$this->bucket();
    unset($bucket[$key]);
    return true;
  }

  public function flush(): bool {
    if (!$this->start()) {
      return false;
    }
    $_SESSION['og_cache'][$this->og->slug()] = [];
    return true;
  }
}

