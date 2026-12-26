<?php

defined('ABSPATH') || exit;

final class OgRequest {

  private function __construct(
    private readonly string $method,
    private readonly string $path,
    private readonly array  $query,
    private readonly array  $body,
    private readonly array  $headers,
    private readonly string $raw = '',
    private readonly array  $files = [],
    private readonly string $base = '',
  ) {}

  public static function internal(string $method, string $path, array $body, self $from): self {
    return new self(
      strtoupper($method),
      '/' . trim($path, '/'),
      [],
      $body,
      $from->headers,
      $body !== [] ? (string) json_encode($body) : '',
    );
  }

  public static function fromGlobals(): self {
    $method = strtoupper(self::server('REQUEST_METHOD', 'GET'));
    $method = self::methodOverride($method);

    $rawPath = wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the path is used, matched against the registered routes.

    if (defined('OG_BASE_PATH') && OG_BASE_PATH !== '' && stripos($rawPath, OG_BASE_PATH) === 0) {
      $rawPath = substr($rawPath, strlen(OG_BASE_PATH)) ?: '/';
    }

    $raw = self::rawInput();

    return new self(
      method:  $method,
      path:    self::normalizePath($rawPath),
      query:   wp_unslash($_GET), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended -- raw request container like WP_REST_Request: each route validates and sanitizes the fields it uses; auth/nonce is checked by its middleware.
      body:    self::parseBody($raw),
      headers: self::globalsHeaders(),
      raw:     $raw,
      files:   $_FILES, // phpcs:ignore WordPress.Security.NonceVerification.Missing -- raw request container: uploads go through og_move_uploaded_file (wp_handle_upload) in the route that accepts them.
      base:    self::globalsBase(),
    );
  }

  public static function fromWp(object $req, string $routeParam = 'route'): self {
    $headers = [];
    foreach ($req->get_headers() as $name => $values) {
      $headers[str_replace('_', '-', strtolower($name))] = is_array($values) ? implode(', ', $values) : $values;
    }

    return new self(
      method:  strtoupper($req->get_method()),
      path:    self::normalizePath((string) $req->get_param($routeParam)),
      query:   $req->get_query_params(),
      body:    $req->get_json_params() ?: $req->get_body_params(),
      headers: $headers,
      raw:     (string) $req->get_body(),
      files:   $req->get_file_params(),
      base:    function_exists('home_url') ? rtrim((string) home_url(), '/') : '',
    );
  }

  public function method(): string { return $this->method; }
  public function path(): string   { return $this->path; }

  public function isMethod(string $m): bool { return $this->method === strtoupper($m); }

  public function query(?string $key = null, mixed $default = null): mixed {
    if ($key === null) return $this->query;
    return $this->query[$key] ?? $default;
  }

  public function input(?string $key = null, mixed $default = null): mixed {
    if ($key === null) return $this->body;
    return $this->body[$key] ?? $default;
  }

  public function get(string $key, mixed $default = null): mixed {
    return $this->body[$key] ?? $this->query[$key] ?? $default;
  }

  public function int(string $key, int $default = 0): int {
    $v = $this->get($key);
    if (is_int($v)) {
      return $v;
    }
    if (is_bool($v)) {
      return (int) $v;
    }
    if ((is_string($v) || is_float($v)) && is_numeric(trim((string) $v))) {
      return (int) (float) trim((string) $v);
    }
    return $default;
  }

  public function string(string $key, string $default = ''): string {
    $v = $this->get($key);
    return is_string($v) || is_int($v) || is_float($v) ? trim((string) $v) : $default;
  }

  public function bool(string $key, bool $default = false): bool {
    $v = $this->get($key);
    if (is_bool($v)) {
      return $v;
    }
    if (!is_scalar($v)) {
      return $default;
    }
    return filter_var($v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
  }

  public function header(string $name, ?string $default = null): ?string {
    return $this->headers[strtolower($name)] ?? $default;
  }

  public function raw(): string { return $this->raw; }

  public function files(?string $key = null): array {
    if ($key === null) {
      $out = [];
      foreach (array_keys($this->files) as $field) {
        $out[$field] = $this->files($field);
      }
      return $out;
    }

    $input = $this->files[$key] ?? null;
    if (!is_array($input) || !isset($input['name'])) {
      return [];
    }

    if (!is_array($input['name'])) {
      return ($input['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$input];
    }

    $out = [];
    foreach (array_keys($input['name']) as $i) {
      if (($input['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        continue;
      }
      $out[] = [
        'name'     => $input['name'][$i]     ?? '',
        'type'     => $input['type'][$i]     ?? '',
        'tmp_name' => $input['tmp_name'][$i] ?? '',
        'error'    => $input['error'][$i]    ?? UPLOAD_ERR_NO_FILE,
        'size'     => $input['size'][$i]     ?? 0,
      ];
    }
    return $out;
  }

  public function baseUrl(): string { return $this->base; }

  public function bearerToken(): ?string {
    $h = $this->header('authorization') ?? '';
    return preg_match('/^Bearer\s+(.+)$/i', $h, $m) ? trim($m[1]) : null;
  }

  public function wantsJson(): bool {
    $accept = $this->header('accept') ?? '';
    return str_contains($accept, 'application/json') || str_contains($accept, '+json');
  }

  public const CLOUDFLARE = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
    '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
  ];

  public function ip(): string {
    return self::clientIp($_SERVER);
  }

  public static function clientIp(array $server): string {
    $remote = (string) ($server['REMOTE_ADDR'] ?? '');
    if (filter_var($remote, FILTER_VALIDATE_IP) === false) {
      return '0.0.0.0';
    }
    $cf = static fn (string $ip): bool => (bool) array_filter(self::CLOUDFLARE, static fn ($r) => self::inCidr($ip, $r));
    $local = static fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    if ($cf($remote)) {
      $ip = trim((string) ($server['HTTP_CF_CONNECTING_IP'] ?? ''));
      return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : $remote;
    }
    if ($local($remote)) {
      $chain = array_reverse(array_map('trim', explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? ''))));
      foreach ($chain as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP) !== false && !$local($ip) && !$cf($ip)) {
          return $ip;
        }
      }
      $real = trim((string) ($server['HTTP_X_REAL_IP'] ?? ''));
      if (filter_var($real, FILTER_VALIDATE_IP) !== false && !$local($real)) {
        return $real;
      }
    }
    return $remote;
  }

  private static function inCidr(string $ip, string $cidr): bool {
    [$net, $bits] = explode('/', $cidr, 2);
    if (filter_var($ip, FILTER_VALIDATE_IP) === false || filter_var($net, FILTER_VALIDATE_IP) === false) {
      return false;
    }
    $a = inet_pton($ip);
    $b = inet_pton($net);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) {
      return false;
    }
    $bits  = (int) $bits;
    $bytes = intdiv($bits, 8);
    if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
      return false;
    }
    $rest = $bits % 8;
    return $rest === 0 || ((ord($a[$bytes]) ^ ord($b[$bytes])) & (0xff << (8 - $rest)) & 0xff) === 0;
  }

  private static function normalizePath(string $path): string {
    if (($pos = strpos($path, '?')) !== false) {
      $path = substr($path, 0, $pos);
    }
    $path = '/' . trim($path, '/');
    $path = preg_replace('#/+#', '/', $path);
    return $path;
  }

  private static function methodOverride(string $method): string {
    if ($method !== 'POST') {
      return $method;
    }
    $override = isset($_POST['_method']) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only compared against PUT/PATCH/DELETE below.
      ? sanitize_text_field(wp_unslash($_POST['_method'])) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only compared against PUT/PATCH/DELETE below.
      : self::server('HTTP_X_HTTP_METHOD_OVERRIDE');
    $override = $override !== '' ? strtoupper($override) : null;

    return in_array($override, ['PUT', 'PATCH', 'DELETE'], true) ? $override : 'POST';
  }

  private static function rawInput(): string {
    return file_get_contents('php://input') ?: '';
  }

  private static function parseBody(string $raw): array {
    $type = self::server('CONTENT_TYPE');

    if (stripos($type, 'application/json') !== false) {
      $decoded = json_decode($raw, true);
      return is_array($decoded) ? $decoded : [];
    }

    return wp_unslash($_POST); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- raw request container like WP_REST_Request: each route validates and sanitizes the fields it uses; auth/nonce is checked by its middleware.
  }

  private static function globalsHeaders(): array {
    $headers = [];
    foreach ($_SERVER as $key => $value) {
      if (str_starts_with($key, 'HTTP_')) {
        $name = str_replace('_', '-', strtolower(substr($key, 5)));
        $headers[$name] = is_string($value) ? wp_unslash($value) : $value;
      }
    }
    if (isset($_SERVER['CONTENT_TYPE']))   $headers['content-type']   = self::server('CONTENT_TYPE');
    if (isset($_SERVER['CONTENT_LENGTH'])) $headers['content-length'] = self::server('CONTENT_LENGTH');

    if (!isset($headers['authorization']) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
      $headers['authorization'] = self::server('REDIRECT_HTTP_AUTHORIZATION');
    }
    return $headers;
  }

  private static function server(string $key, string $default = ''): string {
    return isset($_SERVER[$key]) && is_scalar($_SERVER[$key]) ? sanitize_text_field(wp_unslash((string) $_SERVER[$key])) : $default;
  }

  private static function globalsBase(): string {
    $host = self::server('HTTP_HOST') ?: self::server('SERVER_NAME');
    if ($host === '') {
      return '';
    }
    $https  = self::server('HTTPS') !== '' && strtolower(self::server('HTTPS')) !== 'off';
    $https  = $https || strtolower(self::server('HTTP_X_FORWARDED_PROTO')) === 'https';
    $scheme = $https ? 'https' : 'http';
    $sub    = defined('OG_BASE_PATH') ? rtrim((string) OG_BASE_PATH, '/') : '';
    return "{$scheme}://{$host}{$sub}";
  }
}

