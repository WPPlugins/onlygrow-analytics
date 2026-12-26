<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class FileHelper implements OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework', 'module' => 'helper/file'];

  public function writeJson(string $path, mixed $data): bool {
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) {
      $this->og->log->error('writeJson: json_encode falló', ['path' => $path, 'error' => json_last_error_msg()], self::LOG);
      return false;
    }
    return $this->write($path, $json);
  }

  public function readJson(string $path, mixed $default = null): mixed {
    if (!is_file($path)) {
      return $default;
    }
    $content = @file_get_contents($path);
    if ($content === false) {
      $this->og->log->error('readJson: no se pudo leer', ['path' => $path], self::LOG);
      return $default;
    }
    $data = json_decode($content, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
      $this->og->log->error('readJson: JSON inválido', ['path' => $path, 'error' => json_last_error_msg()], self::LOG);
      return $default;
    }
    return $data;
  }

  public function write(string $path, string $content): bool {
    if (!$this->ensureDir(dirname($path))) {
      return false;
    }
    $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
      $this->og->log->error('write: no se pudo escribir', ['path' => $path], self::LOG);
      return false;
    }
    if (!@rename($tmp, $path)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic write (temp file + rename) inside the plugin storage/uploads dir.
      wp_delete_file($tmp);
      $this->og->log->error('write: no se pudo renombrar', ['path' => $path], self::LOG);
      return false;
    }
    return true;
  }

  public function append(string $path, string $content): bool {
    if (!$this->ensureDir(dirname($path))) {
      return false;
    }
    if (@file_put_contents($path, $content, FILE_APPEND | LOCK_EX) === false) {
      $this->og->log->error('append: no se pudo escribir', ['path' => $path], self::LOG);
      return false;
    }
    return true;
  }

  public function read(string $path, ?string $default = null): ?string {
    if (!is_file($path)) {
      return $default;
    }
    $content = @file_get_contents($path);
    if ($content === false) {
      $this->og->log->error('read: no se pudo leer', ['path' => $path], self::LOG);
      return $default;
    }
    return $content;
  }

  public function ensureDir(string $path): bool {
    if (is_dir($path)) {
      return true;
    }
    if (!wp_mkdir_p($path)) {
      $this->og->log->error('ensureDir: no se pudo crear', ['path' => $path], self::LOG);
      return false;
    }
    return true;
  }

  public function delete(string $path): bool {
    if (!is_file($path)) {
      return true;
    }
    if (wp_delete_file($path)) {
      return true;
    }
    $this->og->log->error('delete: no se pudo borrar', ['path' => $path], self::LOG);
    return false;
  }

  public function exists(string $path): bool {
    return is_file($path);
  }

  public function copy(string $from, string $to): bool {
    if (!is_file($from)) {
      $this->og->log->error('copy: el origen no existe', ['from' => $from], self::LOG);
      return false;
    }
    if (!$this->ensureDir(dirname($to)) || !@copy($from, $to)) {
      $this->og->log->error('copy: no se pudo copiar', ['from' => $from, 'to' => $to], self::LOG);
      return false;
    }
    return true;
  }

  public function move(string $from, string $to): bool {
    if (!is_file($from)) {
      $this->og->log->error('move: el origen no existe', ['from' => $from], self::LOG);
      return false;
    }
    if (!$this->ensureDir(dirname($to))) {
      return false;
    }
    if (@rename($from, $to) || (@copy($from, $to) && wp_delete_file($from))) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- moving a file inside the plugin storage/uploads dir.
      return true;
    }
    $this->og->log->error('move: no se pudo mover', ['from' => $from, 'to' => $to], self::LOG);
    return false;
  }

  public function size(string $path): ?int {
    $n = is_file($path) ? @filesize($path) : false;
    return $n === false ? null : $n;
  }

  public function modified(string $path): ?int {
    $t = is_file($path) ? @filemtime($path) : false;
    return $t === false ? null : $t;
  }

  public function files(string $dir, string $pattern = '*'): array {
    $out = array_values(array_filter(glob(rtrim($dir, '/') . '/' . $pattern) ?: [], 'is_file'));
    sort($out);
    return $out;
  }

  public function disk(string $name): FileDisk {
    $root = match ($name) {
      'storage' => $this->og->storage(),
      'uploads' => $this->og->uploads(),
      default   => throw new \InvalidArgumentException("disk('{$name}'): disco desconocido (storage|uploads)."), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    };
    return new FileDisk($this, $this->og, $root);
  }

  public function deletePattern(string $pattern): int {
    $files = glob($pattern) ?: [];
    $n = 0;
    foreach ($files as $file) {
      if (is_file($file) && wp_delete_file($file)) {
        $n++;
      }
    }
    return $n;
  }
}

final class FileDisk {

  private const LOG = ['layer' => 'framework', 'module' => 'helper/file'];

  private const BLOCKED = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps',
                           'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'htaccess', 'htpasswd', 'ini'];

  private const EXT_BY_MIME = [
    'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
    'application/pdf' => 'pdf', 'application/json' => 'json', 'text/plain' => 'txt', 'text/csv' => 'csv',
    'application/zip' => 'zip', 'video/mp4' => 'mp4', 'audio/mpeg' => 'mp3', 'audio/ogg' => 'ogg',
  ];

  public function __construct(
    private readonly FileHelper $file,
    private readonly \Og $og,
    private readonly string $root,
  ) {}

  public function path(string $relative = ''): string {
    $rel = str_replace('\\', '/', $relative);
    if (str_contains($rel, "\0") || str_starts_with($rel, '/') || preg_match('#(^|/)\.\.(/|$)#', $rel)
        || preg_match('#^[a-zA-Z]:#', $rel)) {
      $this->og->log->warning('disk: ruta rechazada (sale de la raíz)', ['path' => $relative], self::LOG);
      throw new \InvalidArgumentException("disk: ruta no permitida '{$relative}' (relativa y sin '..')."); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }
    return rtrim($this->root, '/') . ($rel === '' ? '' : '/' . ltrim($rel, '/'));
  }

  public function exists(string $relative): bool             { return $this->file->exists($this->path($relative)); }
  public function content(string $relative, ?string $default = null): ?string { return $this->file->read($this->path($relative), $default); }
  public function json(string $relative, mixed $default = null): mixed        { return $this->file->readJson($this->path($relative), $default); }
  public function size(string $relative): ?int               { return $this->file->size($this->path($relative)); }
  public function modified(string $relative): ?int           { return $this->file->modified($this->path($relative)); }
  public function delete(string $relative): bool             { return $this->file->delete($this->path($relative)); }

  public function put(string $relative, string $content): bool   { return $this->file->write($this->writable($relative), $content); }
  public function putJson(string $relative, mixed $data): bool   { return $this->file->writeJson($this->writable($relative), $data); }
  public function append(string $relative, string $content): bool { return $this->file->append($this->writable($relative), $content); }
  public function copy(string $from, string $to): bool { return $this->file->copy($this->path($from), $this->writable($to)); }
  public function move(string $from, string $to): bool { return $this->file->move($this->path($from), $this->writable($to)); }

  public function files(string $dir = '', string $pattern = '*'): array {
    $base = rtrim($this->root, '/') . '/';
    return array_map(fn($abs) => substr($abs, strlen($base)), $this->file->files($this->path($dir), $pattern));
  }

  public function store(string $dir, array $upload): ?string {
    $tmp  = (string) ($upload['tmp_name'] ?? '');
    $mime = $tmp !== '' && is_file($tmp) ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) : '';
    $name = gmdate('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . (self::EXT_BY_MIME[$mime] ?? 'bin');
    return $this->storeAs($dir, $upload, $name);
  }

  public function storeAs(string $dir, array $upload, string $name): ?string {
    $tmp = (string) ($upload['tmp_name'] ?? '');
    if (($upload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
      $this->og->log->error('disk store: no es una subida válida', ['name' => $upload['name'] ?? null, 'error' => $upload['error'] ?? null], self::LOG);
      return null;
    }
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,150}$/', $name)) {
      $this->og->log->error('disk store: nombre no permitido', ['name' => $name], self::LOG);
      return null;
    }
    $relative = trim($dir, '/') === '' ? $name : trim($dir, '/') . '/' . $name;
    try {
      $abs = $this->writable($relative);
    } catch (\InvalidArgumentException $e) {
      return null;
    }
    if (!$this->file->ensureDir(dirname($abs)) || !og_move_uploaded_file($tmp, $abs, $upload)) {
      $this->og->log->error('disk store: no se pudo guardar', ['path' => $abs], self::LOG);
      return null;
    }
    return $relative;
  }

  private function writable(string $relative): string {
    $abs   = $this->path($relative);
    $parts = explode('.', strtolower(basename($abs)));
    array_shift($parts);
    if (array_intersect($parts, self::BLOCKED) || str_starts_with(basename($abs), '.')) {
      $this->og->log->warning('disk: escritura rechazada (extensión ejecutable u oculta)', ['path' => $relative], self::LOG);
      throw new \InvalidArgumentException("disk: no se escribe '{$relative}' (extensión ejecutable u oculta)."); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }
    return $abs;
  }
}

