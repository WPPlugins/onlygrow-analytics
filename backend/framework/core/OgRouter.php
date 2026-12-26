<?php

defined('ABSPATH') || exit;

final class OgRouter {

  private array $routes = [];

  private string $prefix = '';
  private array  $groupMw = [];

  private array $namedMw = [];

  private array $resources = [];

  public function __construct(
    private readonly Og $og,
  ) {}

  public function get(string $path, mixed $handler): OgRoute    { return $this->add('GET', $path, $handler); }
  public function post(string $path, mixed $handler): OgRoute   { return $this->add('POST', $path, $handler); }
  public function put(string $path, mixed $handler): OgRoute    { return $this->add('PUT', $path, $handler); }
  public function patch(string $path, mixed $handler): OgRoute  { return $this->add('PATCH', $path, $handler); }
  public function delete(string $path, mixed $handler): OgRoute { return $this->add('DELETE', $path, $handler); }

  public function group(string $prefix, callable $define, array|string $mw = []): static {
    $prevPrefix = $this->prefix;
    $prevMw     = $this->groupMw;

    $this->prefix  = $prevPrefix . '/' . trim($prefix, '/');
    $this->groupMw = array_merge($prevMw, (array) $mw);

    $define($this);

    $this->prefix  = $prevPrefix;
    $this->groupMw = $prevMw;
    return $this;
  }

  public function defineMiddleware(string $name, callable|string $mw): static {
    $this->namedMw[$name] = $mw;
    return $this;
  }

  public function resource(string $path, string $controller, array|string $mw = []): static {
    $mw    = (array) $mw;
    $write = array_merge($mw, ['json']);

    $this->get($path,           "{$controller}@list")->middleware($mw);
    $this->get("{$path}/{id}",  "{$controller}@show")->middleware($mw);
    $this->post($path,          "{$controller}@store")->middleware($write);
    $this->put("{$path}/{id}",  "{$controller}@store")->middleware($write);
    $this->delete("{$path}/{id}", "{$controller}@delete")->middleware($mw);

    $this->post("{$path}/{id}/restore", "{$controller}@restore")->middleware($mw);
    $this->delete("{$path}/{id}/force", "{$controller}@destroy")->middleware($mw);

    $this->resources[] = [
      'path'       => '/' . trim($this->prefix . '/' . trim($path, '/'), '/'),
      'controller' => $controller,
      'middleware' => array_values($mw),
    ];
    return $this;
  }

  public function list(): array {
    $label = fn(mixed $x): string => is_string($x) ? $x : ($x instanceof Closure ? 'closure' : get_debug_type($x));
    $out = [];
    foreach ($this->routes as $method => $routes) {
      foreach ($routes as $r) {
        $out[] = [
          'method'     => $method,
          'path'       => $r->path,
          'middleware' => array_map($label, $r->mw),
          'handler'    => $label($r->handler),
        ];
      }
    }
    usort($out, fn($a, $b) => [$a['path'], $a['method']] <=> [$b['path'], $b['method']]);
    return $out;
  }

  public function resources(): array {
    return $this->resources;
  }

  private function add(string $method, string $path, mixed $handler): OgRoute {
    $full = $this->prefix . '/' . trim($path, '/');
    $full = '/' . trim(preg_replace('#/+#', '/', $full), '/');

    [$regex, $keys] = $this->compile($full);

    $route = new OgRoute($regex, $keys, $handler, $this->groupMw, $full);
    $this->routes[$method][] = $route;
    return $route;
  }

  private function compile(string $path): array {
    $keys = [];
    $regex = preg_replace_callback('#\{([^}]+)\}#', function ($m) use (&$keys) {
      [$name, $pattern] = array_pad(explode(':', $m[1], 2), 2, '[^/]+');
      $keys[] = $name;
      return '(' . $pattern . ')';
    }, $path);

    return ['#^' . $regex . '$#', $keys];
  }

  public function dispatch(OgRequest $req): void {
    $this->profile($req, $this->resolve($req))->send();
  }

  public function handle(OgRequest $req): OgResponse {
    return $this->profile($req, $this->resolve($req));
  }

  private function profile(OgRequest $req, OgResponse $res): OgResponse {
    try {
      if (!class_exists('OgDb', false)) {
        $v = ['queries' => 0, 'ms' => 0.0];
      } elseif (str_starts_with($req->path(), '/_og/')) {
        $v = ['queries' => OgDb::stats()['count'], 'ms' => round(OgDb::stats()['ms'], 1)];
      } else {
        $v = $this->og->db()->volume($req->method() . ' ' . $req->path());
      }
      if (Og::isDev()) {
        $start = isset($_SERVER['REQUEST_TIME_FLOAT']) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime(true);
        $res->header('X-Og-Queries', (string) $v['queries'])
            ->header('X-Og-Query-Ms', (string) $v['ms'])
            ->header('X-Og-Time-Ms', (string) round((microtime(true) - $start) * 1000));
      }
    } catch (Throwable) {
    }
    return $res;
  }

  private function remoteEnv(OgRequest $req): ?OgResponse {
    $env = (string) ($req->query('env') ?? $req->input('env') ?? '');
    if ($env === '' || !Og::isDev()) {
      return null;
    }
    if (str_starts_with($req->path(), '/_og/db/query') || str_starts_with($req->path(), '/_og/migrate')) {
      return null;
    }

    if (!$this->og->auth->isOperator() && !$this->readOnlyQueryToken($req)) {
      return OgResponse::json([
        'error'   => 'env_no_autorizado',
        'message' => "Operar el entorno '{$env}' exige el dev-token (header X-Dev-Token). "
                   . 'Sin él la petición usaría tu base local sin avisar, así que se corta. '
                   . 'Desde el NAVEGADOR (que no manda cabeceras) añade &dev_token=… a la URL: '
                   . 'vale solo para GET, y solo en desarrollo.',
      ], 403);
    }

    $envs = (array) $this->og->config('database');
    if (!isset($envs[$env]) || !is_array($envs[$env]) || empty($envs[$env]['name'])) {
      $disp = implode(', ', array_keys(array_filter($envs, 'is_array')));
      return OgResponse::json([
        'error'   => 'env_no_configurado',
        'message' => "No hay credenciales para '{$env}' en app/config/database.php. Disponibles: {$disp}",
      ], 400);
    }

    try {
      $this->og->useDb($this->og->dbFor($envs[$env]));
    } catch (\Throwable $e) {
      return OgResponse::json([
        'error'   => 'env_sin_conexion',
        'message' => "No se pudo conectar a '{$env}': " . $e->getMessage(),
      ], 502);
    }

    $this->og->cache->ram()->set('og.remote_env', $env);
    $this->og->log->warning('operando contra otro entorno', [
      'env' => $env, 'method' => $req->method(), 'path' => $req->path(),
    ], ['layer' => 'framework', 'module' => 'remote-env']);

    return null;
  }

  private function readOnlyQueryToken(OgRequest $req): bool {
    if ($req->method() !== 'GET') {
      return false;
    }

    $real = (string) $this->og->config('dev.token', '');
    if ($real === '') {
      return false;
    }

    $given = (string) ($req->query('dev_token') ?? '');

    return $given === '' ? true : hash_equals($real, $given);
  }

  private function devDelay(OgRequest $req): void {
    if (!Og::isDev()) {
      return;
    }
    $delay = (float) $req->query('_delay', 0);
    if ($delay > 0) {
      usleep((int) (min($delay, 10.0) * 1_000_000));
    }
  }

  private function resolve(OgRequest $req): OgResponse {
    Og::setCurrent($this->og->slug());

    $this->devDelay($req);

    if ($stop = $this->remoteEnv($req)) {
      return $stop;
    }

    $method = $req->method();

    $candidates = $this->routes[$method] ?? [];
    if ($candidates === [] && $method === 'HEAD') {
      $candidates = $this->routes['GET'] ?? [];
    }

    foreach ($candidates as $route) {
      if (!preg_match($route->regex, $req->path(), $m)) {
        continue;
      }

      $params = [];
      foreach ($route->keys as $i => $key) {
        $params[$key] = $m[$i + 1];
      }

      try {
        foreach ($route->mw as $mw) {
          $result = $this->runMiddleware($mw, $req);
          if ($result instanceof OgResponse) {
            return $result;
          }
        }
        return OgResponse::from($this->exec($route->handler, $req, array_values($params)));
      } catch (Throwable $e) {
        return $this->error($e, $req);
      }
    }

    if ($allowed = $this->methodsFor($req->path(), $method)) {
      return $this->methodNotAllowed($req, $allowed);
    }
    return $this->notFound($req);
  }

  private function methodsFor(string $path, string $except): array {
    $out = [];
    foreach ($this->routes as $m => $routes) {
      if ($m === $except) {
        continue;
      }
      foreach ($routes as $r) {
        if (preg_match($r->regex, $path)) {
          $out[] = $m;
          break;
        }
      }
    }
    return $out;
  }

  private function exec(mixed $handler, OgRequest $req, array $params): mixed {
    if ($handler instanceof Closure) {
      return $handler($req, ...$params);
    }

    if (is_array($handler) && is_callable($handler)) {
      return $handler($req, ...$params);
    }

    if (is_string($handler) && str_contains($handler, '@')) {
      [$target, $method] = explode('@', $handler, 2);

      $type = 'controller';
      if (str_contains($target, ':')) {
        [$maybeType, $rest] = explode(':', $target, 2);
        if (in_array($maybeType, $this->og->resolverTypes(), true)) {
          $type   = $maybeType;
          $target = $rest;
        }
      }

      $obj = $this->og->make($type, $target);

      if (!method_exists($obj, $method)) {
        throw new RuntimeException("El {$type} '{$target}' no tiene el método '{$method}'."); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
      }

      if ($obj instanceof OgController && ($deny = $obj->abilityGate($method, $params))) {
        return $deny;
      }

      return $obj->$method($req, ...$params);
    }

    throw new InvalidArgumentException('Handler de ruta no reconocido: ' . get_debug_type($handler) . '.'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
  }

  private function runMiddleware(mixed $mw, OgRequest $req): ?OgResponse {
    if ($mw instanceof Closure) {
      return $mw($req);
    }

    if (is_string($mw)) {
      $params = [];
      $name = $mw;
      if (str_contains($mw, ':')) {
        [$name, $rest] = explode(':', $mw, 2);
        $params = explode(',', $rest);
      }

      if (isset($this->namedMw[$name])) {
        return $this->runMiddleware($this->namedMw[$name], $req);
      }

      $obj = $this->og->make('middleware', $name);
      if (!$obj instanceof OgMiddleware) {
        throw new RuntimeException("El middleware '{$name}' debe implementar OgMiddleware."); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
      }
      return $obj->handle($req, ...$params);
    }

    if (is_callable($mw)) {
      return $mw($req);
    }

    throw new InvalidArgumentException('Middleware no válido: ' . get_debug_type($mw) . '.'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
  }

  private function notFound(OgRequest $req): OgResponse {
    $this->logMiss('ruta no encontrada (404)', $req);
    return OgResponse::json([
      'error'   => 'not_found',
      'message' => $this->og->lang->get('core.route_not_found'),
      'path'    => $req->path(),
    ], 404);
  }

  private function methodNotAllowed(OgRequest $req, array $allowed): OgResponse {
    $this->logMiss('método no permitido (405)', $req, ['allowed' => $allowed]);
    return OgResponse::json([
      'error'   => 'method_not_allowed',
      'message' => $this->og->lang->get('core.method_not_allowed', ['allowed' => implode(', ', $allowed)]),
      'path'    => $req->path(),
      'allowed' => $allowed,
    ], 405)->header('Allow', implode(', ', $allowed));
  }

  private function logMiss(string $msg, OgRequest $req, array $extra = []): void {
    try {
      if ($this->og->throttle->hit('log-miss:' . $req->ip(), 30, 3600) !== 0) {
        return;
      }
      $this->og->log->warning($msg, [
        'method' => $req->method(),
        'path'   => $req->path(),
        'ip'     => $req->ip(),
        'agent'  => mb_substr((string) $req->header('User-Agent'), 0, 120),
      ] + $extra, ['layer' => 'framework', 'module' => 'router']);
    } catch (Throwable) {
    }
  }

  private function error(Throwable $e, OgRequest $req): OgResponse {
    for ($x = $e; $x !== null; $x = $x->getPrevious()) {
      if ($x instanceof RuntimeException && class_exists('OgDb', false) && $x->getCode() === OgDb::TIMEOUT) {
        return OgResponse::json(['error' => 'query_timeout', 'message' => $this->og->lang->get('core.query_timeout')], 503);
      }
    }
    try {
      $this->og->log->exception($e, [
        'layer'  => 'framework',
        'module' => 'router',
        'path'   => $req->method() . ' ' . $req->path(),
      ]);
    } catch (Throwable) {
    }

    $payload = ['error' => 'server_error'];

    if (Og::debug()) {
      $payload['message'] = $e->getMessage();
      $payload['type']    = $e::class;
      $payload['file']    = $e->getFile() . ':' . $e->getLine();
    }

    return OgResponse::json($payload, 500);
  }
}

final class OgRoute {
  public function __construct(
    public readonly string $regex,
    public readonly array  $keys,
    public readonly mixed  $handler,
    public array $mw,
    public readonly string $path = '',
  ) {}

  public function middleware(array|string $mw): static {
    $this->mw = array_merge($this->mw, (array) $mw);
    return $this;
  }
}

