<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class HttpHelper implements OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework', 'module' => 'helper/http'];

  private const CA_BUNDLE = __DIR__ . '/../certs/cacert.pem';

  private ?object $transport = null;

  public function get(string $url, array $options = []): array {
    return $this->request('GET', $url, null, $options);
  }

  public function post(string $url, mixed $data = null, array $options = []): array {
    return $this->request('POST', $url, $data, $options);
  }

  public function put(string $url, mixed $data = null, array $options = []): array {
    return $this->request('PUT', $url, $data, $options);
  }

  public function delete(string $url, array $options = []): array {
    return $this->request('DELETE', $url, null, $options);
  }

  public function patch(string $url, mixed $data = null, array $options = []): array {
    return $this->request('PATCH', $url, $data, $options);
  }

  public function to(string $url): HttpRequest {
    return new HttpRequest($this, $this->og->url, $url);
  }

  public function finalUrl(string $url, array $options = []): ?string {
    foreach (['HEAD', 'GET'] as $method) {
      $res = $this->transport()->send([
        'method'        => $method,
        'url'           => $url,
        'headers'       => [],
        'body'          => null,
        'timeout'       => (int) ($options['timeout'] ?? 15),
        'ssl_verify'    => true,
        'follow'        => true,
        'max_redirects' => 10,
        'stream'        => false,
        'nobody'        => $method === 'HEAD',
        'user_agent'    => (string) ($options['user_agent'] ?? 'Mozilla/5.0 (compatible; OnlyGrow/1.0)'),
      ]);
      $ok     = $res['error'] === null;
      $status = $res['status'];
      $final  = $res['final'];
      $errmsg = (string) $res['error'];

      if ($ok && $status > 0 && $status < 400) {
        return $final !== '' ? $final : $url;
      }
      if ($method === 'GET') {
        $this->og->log->warning('no se pudo resolver a dónde lleva una URL', [
          'url' => $url, 'status' => $status, 'error' => $errmsg ?: null,
        ], self::LOG);
      }
    }

    return null;
  }

  public function externalError(array $res, array $map = []): array {
    $data = $res['data'] ?? null;
    $map  = array_merge([
      'message' => ['error.error_user_msg', 'error.message', 'message', 'error'],
      'title'   => ['error.error_user_title', 'title'],
      'code'    => ['error.code', 'code', 'status'],
    ], $map);

    $pick = function (array $paths) use ($data) {
      foreach ($paths as $path) {
        $v = $this->dig($data, $path);
        if ($v !== null && $v !== '') { return $v; }
      }
      return null;
    };

    return [
      'message' => $pick($map['message']) ?? ($res['error'] ?? null),
      'title'   => $pick($map['title']),
      'code'    => $pick($map['code']) ?? ($res['status'] ?? null),
    ];
  }

  private function request(string $method, string $url, mixed $data, array $options): array {
    $cfg = array_merge([
      'timeout'    => 30,
      'headers'    => [],
      'ssl_verify' => true,
      'auto_json'  => true,
      'stream'     => false,
      'follow'     => false,
    ], $options);

    $keep = str_ends_with($url, '/') && substr_count($url, '/') > 3 && !str_contains($url, '?') && !str_contains($url, '#');
    $url  = $this->og->url->normalize($url) . ($keep ? '/' : '');
    $temp = null;

    try {
      $M   = strtoupper($method);
      $res = $this->transport()->send([
        'method'        => $M,
        'url'           => $url,
        'headers'       => $cfg['headers'],
        'body'          => $data !== null && in_array($M, ['POST', 'PUT', 'PATCH'], true) ? $this->encodeBody($data, $cfg['headers']) : null,
        'timeout'       => (int) $cfg['timeout'],
        'ssl_verify'    => (bool) $cfg['ssl_verify'],
        'follow'        => (bool) $cfg['follow'],
        'max_redirects' => 5,
        'stream'        => (bool) $cfg['stream'],
        'nobody'        => false,
        'user_agent'    => null,
      ]);
      $status = $res['status'];
      $body   = $res['body'];
      $temp   = $res['stream'];

      if ($res['error'] !== null) {
        $this->og->log->error('http request falló', ['url' => $url, 'error' => $res['error']], self::LOG);
        return $this->response(false, null, null, $status, null, $res['error']);
      }

      $ok = $status >= 200 && $status < 300;

      if ($cfg['stream']) {
        if (!$ok) {
          if ($temp) { fclose($temp); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing the download handle the transport opened.
          return $this->response(false, null, null, $status, null, "HTTP {$status}");
        }
        return $this->response(true, null, null, $status, $temp, null);
      }

      $decoded = $body;
      if ($cfg['auto_json'] && is_string($body) && $this->og->str->isJson($body)) {
        $decoded = json_decode($body, true);
      }

      return $this->response($ok, $decoded, is_string($body) ? $body : null, $status, null, $ok ? null : "HTTP {$status}");

    } catch (\Throwable $e) {
      if ($temp) { fclose($temp); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing the download handle the transport opened.
      $this->og->log->exception($e, self::LOG);
      return $this->response(false, null, null, 0, null, $e->getMessage());
    }
  }

  private function encodeBody(mixed $data, array $headers): mixed {
    foreach ($headers as $h) {
      if (stripos($h, 'content-type: application/json') === 0) {
        return is_string($data) ? $data : json_encode($data);
      }
    }
    return $data;
  }

  private function transport(): object {
    if ($this->transport !== null) {
      return $this->transport;
    }
    if (\Og::isWordPress() && function_exists('wp_remote_request')) {
      require_once __DIR__ . '/http/OgWpHttpTransport.php';
      return $this->transport = new Http\OgWpHttpTransport();
    }
    require_once __DIR__ . '/http/OgCurlTransport.php';
    return $this->transport = new Http\OgCurlTransport(self::CA_BUNDLE);
  }

  private function response(bool $success, mixed $data, ?string $raw, int $status, mixed $stream, ?string $error): array {
    return compact('success', 'data', 'raw', 'status', 'stream', 'error');
  }

  private function dig(mixed $data, string $path): mixed {
    foreach (explode('.', $path) as $seg) {
      if (!is_array($data) || !array_key_exists($seg, $data)) { return null; }
      $data = $data[$seg];
    }
    return is_scalar($data) ? $data : null;
  }
}

final class HttpRequest {

  private array $headers = [];
  private array $query   = [];
  private array $options = [];
  private int   $retries = 0;
  private int   $retryMs = 300;

  public function __construct(
    private readonly HttpHelper $http,
    private readonly UrlHelper $urls,
    private readonly string $url,
  ) {}

  public function withToken(string $token, string $type = 'Bearer'): self { return $this->withHeaders(['Authorization' => "{$type} {$token}"]); }
  public function withBasicAuth(string $user, string $pass): self       { return $this->withHeaders(['Authorization' => 'Basic ' . base64_encode("{$user}:{$pass}")]); }
  public function asJson(): self                                        { return $this->withHeaders(['Content-Type' => 'application/json', 'Accept' => 'application/json']); }
  public function accept(string $type): self                            { return $this->withHeaders(['Accept' => $type]); }

  public function withHeaders(array $headers): self {
    $c = clone $this;
    foreach ($headers as $name => $value) {
      $c->headers[strtolower((string) $name)] = $name . ': ' . str_replace(["\r", "\n"], '', (string) $value);
    }
    return $c;
  }

  public function withQuery(array $query): self { $c = clone $this; $c->query = $query + $this->query; return $c; }
  public function timeout(int $seconds): self   { return $this->with('timeout', $seconds); }
  public function followRedirects(bool $on = true): self { return $this->with('follow', $on); }
  public function stream(bool $on = true): self { return $this->with('stream', $on); }

  public function retry(int $times, int $sleepMs = 300): self {
    $c = clone $this; $c->retries = max(0, $times); $c->retryMs = max(0, $sleepMs); return $c;
  }

  public function get(): array                  { return $this->send('GET'); }
  public function delete(): array               { return $this->send('DELETE'); }
  public function post(mixed $data = null): array  { return $this->send('POST', $data); }
  public function put(mixed $data = null): array   { return $this->send('PUT', $data); }
  public function patch(mixed $data = null): array { return $this->send('PATCH', $data); }

  private function with(string $key, mixed $value): self { $c = clone $this; $c->options[$key] = $value; return $c; }

  private function send(string $method, mixed $data = null): array {
    $url  = $this->query !== [] ? $this->urls->withQuery($this->url, $this->query) : $this->url;
    $opts = $this->options + ['headers' => array_values($this->headers)];
    $call = match ($method) {
      'GET'    => fn() => $this->http->get($url, $opts),
      'DELETE' => fn() => $this->http->delete($url, $opts),
      'POST'   => fn() => $this->http->post($url, $data, $opts),
      'PUT'    => fn() => $this->http->put($url, $data, $opts),
      'PATCH'  => fn() => $this->http->patch($url, $data, $opts),
    };
    $res   = $call();
    $tries = $method === 'GET' ? $this->retries : 0;
    for ($i = 1; $i <= $tries && !$res['success'] && ($res['status'] === 0 || $res['status'] >= 500); $i++) {
      usleep($this->retryMs * 1000 * (2 ** ($i - 1)));
      $res = $call();
    }
    return $res;
  }
}

