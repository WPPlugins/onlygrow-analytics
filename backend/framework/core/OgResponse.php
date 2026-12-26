<?php

defined('ABSPATH') || exit;

final class OgResponse {

  private mixed $body;

  private ?string $source = null;

  public function __construct(
    mixed $body = null,
    private int $status = 200,
    private array $headers = [],
  ) {
    $this->body = $body;
  }

  public static function json(mixed $data, int $status = 200): self {
    return (new self($data, $status))->header('Content-Type', 'application/json; charset=utf-8');
  }

  public static function text(string $body, int $status = 200): self {
    return (new self($body, $status))->header('Content-Type', 'text/html; charset=utf-8');
  }

  public static function noContent(): self {
    return new self(null, 204);
  }

  public static function file(string $path, ?string $mime = null, bool $download = false, ?string $as = null): self {
    $mtime = @filemtime($path);
    $size  = @filesize($path);

    $etag = ($mtime !== false && $size !== false)
      ? '"' . dechex((int) $mtime) . '-' . dechex((int) $size) . '"'
      : null;

    $cache = function (self $r) use ($etag, $mtime): self {
      if ($etag !== null) {
        $r->header('ETag', $etag);
      }
      if ($mtime !== false) {
        $r->header('Last-Modified', gmdate('D, d M Y H:i:s', (int) $mtime) . ' GMT');
      }
      return $r->header('Cache-Control', 'public, max-age=31536000, immutable');
    };

    if ($etag !== null && self::sinCambios($etag, $mtime === false ? null : (int) $mtime)) {
      return $cache(new self(null, 304));
    }

    $body = @file_get_contents($path);
    if ($body === false) {
      return self::json(['error' => 'file_unreadable'], 404);
    }
    $name = $as ?? basename($path);
    return $cache((new self($body, 200))
      ->header('Content-Type', $mime ?: 'application/octet-stream')
      ->header('Content-Length', (string) strlen($body))
      ->header('Content-Disposition', ($download ? 'attachment' : 'inline') . '; filename="' . str_replace('"', '', $name) . '"'));
  }

  private static function sinCambios(string $etag, ?int $mtime): bool {
    $inm = isset($_SERVER['HTTP_IF_NONE_MATCH']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_IF_NONE_MATCH'])) : '';
    if ($inm !== '') {
      if ($inm === '*') {
        return true;
      }
      foreach (explode(',', $inm) as $candidato) {
        if (ltrim(trim($candidato), 'W/') === $etag) {
          return true;
        }
      }
      return false;
    }

    $ims = isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_IF_MODIFIED_SINCE'])) : '';
    if ($ims === '' || $mtime === null) {
      return false;
    }
    $desde = strtotime($ims);
    return $desde !== false && $mtime <= $desde;
  }

  private static bool $flushed = false;

  public static function flushed(): bool {
    return self::$flushed;
  }

  public static function flushAndContinue(mixed $data = ['success' => true], int $status = 200, int $timeLimit = 120): void {
    if (self::$flushed) {
      return;
    }
    self::$flushed = true;

    ignore_user_abort(true);
    if ($timeLimit > 0) {
      set_time_limit($timeLimit); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- only for our own request after flushAndContinue(): the response is already sent and the background work needs its own time budget.
    }

    $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($body === false) {
      $body = '{"success":true}';
    }

    if (!headers_sent()) {
      http_response_code($status);
      header('Content-Type: application/json; charset=utf-8');
      header('Content-Length: ' . strlen($body));
      header('Connection: close');
    }

    echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw response body (JSON or a file) sent with its own Content-Type; escaping would corrupt it.

    while (ob_get_level() > 0) {
      ob_end_flush();
    }
    flush();

    if (function_exists('fastcgi_finish_request')) {
      fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
      litespeed_finish_request();
    }
  }

  public static function redirect(string $to, int $status = 302): self {
    return (new self(null, $status))->header('Location', $to);
  }

  public static function download(string $path, ?string $name = null, ?string $mime = null): self {
    $body = is_file($path) ? @file_get_contents($path) : false;
    if ($body === false) {
      return self::json(['error' => 'file_unreadable'], 404);
    }
    $mime ??= (string) ((new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream');
    $r = self::attachment($body, $name ?? basename($path), $mime);
    $r->source = $path;
    return $r;
  }

  public static function downloadContent(string|callable $content, string $name, string $mime = 'application/octet-stream'): self {
    if (is_callable($content)) {
      ob_start();
      try {
        $content();
      } finally {
        $content = (string) ob_get_clean();
      }
    }
    return self::attachment($content, $name, $mime);
  }

  public function deleteAfterSend(): self {
    if ($this->source !== null && is_file($this->source) && !wp_delete_file($this->source)) {
      try {
        og()->log->warning('deleteAfterSend: no se pudo borrar', ['path' => $this->source], ['layer' => 'framework', 'module' => 'response']);
      } catch (\Throwable) {
      }
    }
    $this->source = null;
    return $this;
  }

  private static function attachment(string $body, string $name, string $mime): self {
    return (new self($body, 200))
      ->header('Content-Type', $mime)
      ->header('Content-Length', (string) strlen($body))
      ->header('Content-Disposition', 'attachment; filename="' . str_replace(['"', "\r", "\n"], '', $name) . '"')
      ->header('Cache-Control', 'no-store');
  }

  public static function external(?string $error, ?string $title = null, mixed $code = null, array $extra = []): self {
    return self::json([
      'ok'             => false,
      'external_error' => $error,
      'external_title' => $title,
      'external_code'  => $code,
    ] + $extra, 200);
  }

  public static function from(mixed $value): self {
    if ($value instanceof self)      return $value;
    if ($value === null)             return self::noContent();
    if (is_string($value))           return self::text($value);
    if (is_array($value) || is_object($value)) return self::json($value);

    return self::json($value);
  }

  public function status(int $code): self { $this->status = $code; return $this; }

  public function header(string $name, string $value): self {
    $this->headers[$name] = $value;
    return $this;
  }

  public function getStatus(): int   { return $this->status; }
  public function getHeaders(): array { return $this->headers; }
  public function getBody(): mixed   { return $this->body; }

  public function render(): string {
    if ($this->body === null) {
      return '';
    }
    $type = $this->headers['Content-Type'] ?? '';
    if (str_contains($type, 'json') || is_array($this->body) || is_object($this->body)) {
      $json = json_encode($this->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      if ($json === false) {
        throw new JsonException('json_encode: ' . json_last_error_msg()); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
      }
      return $json;
    }
    return (string) $this->body;
  }

  public function send(): void {
    if (self::$flushed) {
      return;
    }

    try {
      $body = $this->render();
    } catch (\Throwable $e) {
      $this->status  = 500;
      $this->headers = ['Content-Type' => 'application/json; charset=utf-8'];
      $body = '{"error":"server_error"}';
      try {
        og()->log->error('Respuesta no serializable: ' . $e->getMessage(), ['module' => 'response']);
      } catch (\Throwable) {
      }
    }

    if (!headers_sent()) {
      http_response_code($this->status);
      foreach ($this->headers as $name => $value) {
        header("{$name}: {$value}");
      }
    }

    $metodo = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : 'GET';
    if ($metodo === 'HEAD' || $this->status === 304) {
      return;
    }
    echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw response body (JSON or a file) sent with its own Content-Type; escaping would corrupt it.
  }
}

