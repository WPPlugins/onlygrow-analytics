<?php

defined('ABSPATH') || exit;

final class Og {

  private static array $instances = [];

  private static ?string $current = null;

  private static ?string $frameworkPath    = null;
  private static ?string $frameworkVersion = null;
  private static ?string $env              = null;
  private static ?bool   $debug            = null;

  private ?string $storagePath = null;

  private ?string $storageRoot = null;
  private ?string $ns          = null;
  private ?OgResolver $resolver = null;
  private ?OgConfig $config     = null;
  private ?OgRouter $router     = null;
  private ?OgRequest $request   = null;
  private bool $requestFromWp   = false;
  private ?OgDb $db             = null;
  private bool $routesLoaded    = false;
  private ?array $activeExtensions = null;

  private array $made = [];

  private function __construct(
    private readonly string $slug,
    private readonly string $dir,
  ) {}

  public static function bindFramework(string $path, string $version): void {
    if (self::$frameworkPath !== null) {
      throw new RuntimeException(
        'El framework ya fue vinculado desde ' . self::$frameworkPath . '. ' . // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
        'Dos frameworks arrancando en la misma petición.'
      );
    }
    self::$frameworkPath    = self::normalize($path);
    self::$frameworkVersion = $version;
  }

  public static function open(string $slug, string $dir): self {
    return self::$instances[$slug] ??= new self($slug, self::normalize($dir));
  }

  public static function get(?string $slug = null): self {
    if ($slug !== null) {
      return self::$instances[$slug]
        ?? throw new RuntimeException("og('{$slug}'): ese plugin no arrancó."); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }

    if (count(self::$instances) === 1) {
      return reset(self::$instances);
    }

    if (!self::$instances) {
      throw new RuntimeException('og(): ningún plugin OnlyGrow ha arrancado todavía.');
    }

    throw new RuntimeException(
      'og() sin slug es ambiguo, hay ' . count(self::$instances) . ' plugins activos: ' .
      implode(', ', array_keys(self::$instances)) . ". Usa og('slug')." // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    );
  }

  public static function current(): ?self {
    if (self::$current !== null && isset(self::$instances[self::$current])) {
      return self::$instances[self::$current];
    }
    return count(self::$instances) === 1 ? reset(self::$instances) : null;
  }

  public static function setCurrent(string $slug): void {
    self::$current = $slug;
  }

  public static function serving(): ?self {
    return self::$current !== null ? (self::$instances[self::$current] ?? null) : null;
  }

  public static function frameworkVersion(): string {
    return self::$frameworkVersion ?? throw new RuntimeException('El framework no ha arrancado.');
  }

  public static function framework(string $sub = ''): string {
    $path = self::$frameworkPath ?? throw new RuntimeException('El framework no ha arrancado.');
    return self::join($path, $sub);
  }

  public function slug(): string { return $this->slug; }

  public function short(): string {
    $short = (string) $this->config('app.short', '');
    return preg_match('#^[a-z0-9]+(-[a-z0-9]+)*$#', $short) ? $short : $this->slug;
  }

  public function restNamespace(): string {
    return 'og/' . $this->short();
  }

  public function dir(string $sub = ''): string {
    return self::join($this->dir, $sub);
  }

  public function backendDir(string $sub = ''): string { return self::join($this->dir('backend'), $sub); }
  public function appDir(string $sub = '')    : string { return self::join($this->backendDir('app'), $sub); }
  public function middleDir(string $sub = '') : string { return self::join($this->backendDir('middle'), $sub); }

  public function app(): OgLayer    { return $this->layer('app'); }
  public function middle(): OgLayer { return $this->layer('middle'); }
  public function core(): OgLayer   { return $this->layer('framework'); }

  private function layer(string $name): OgLayer {
    require_once self::framework('core/OgLayer.php');
    return new OgLayer($this, $name);
  }

  public function storage(string $sub = ''): string {
    return self::join($this->storageRoot(), $sub);
  }

  private function storageRoot(): string {
    if ($this->storageRoot !== null) {
      return $this->storageRoot;
    }
    $base = $this->writableBase();
    if (!self::isWordPress()) {
      return $this->storageRoot = $base . '/storage';
    }
    $salt = (defined('AUTH_SALT') ? AUTH_SALT : '') . (defined('SECURE_AUTH_KEY') ? SECURE_AUTH_KEY : '');
    $root = $base . '/storage-' . substr(hash('sha256', 'onlygrow-storage|' . $this->slug . '|' . $salt), 0, 16);
    if (!is_dir($root) && is_dir($base . '/storage')) {
      @rename($base . '/storage', $root); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- one-time move of the plugin's own storage dir to its protected name.
    }
    self::protectDir($root);
    return $this->storageRoot = $root;
  }

  private static function protectDir(string $dir): void {
    if (is_file($dir . '/.htaccess')) {
      return;
    }
    wp_mkdir_p($dir);
    @file_put_contents($dir . '/.htaccess', "# OnlyGrow storage: never served.
Require all denied
<IfModule !mod_authz_core.c>
  Deny from all
</IfModule>
"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- see comment above.
    @file_put_contents($dir . '/index.php', "<?php
// Silence is golden.
"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- see comment above.
  }

  public function uploads(string $sub = ''): string {
    return self::join($this->writableBase() . '/uploads', $sub);
  }

  private function writableBase(): string {
    if ($this->storagePath === null) {
      $this->storagePath = self::isWordPress()
        ? self::normalize(wp_upload_dir()['basedir']) . '/onlygrow/' . $this->slug
        : $this->dir;
    }
    return $this->storagePath;
  }

  public function ns(): string {
    return $this->ns ??= str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $this->slug)));
  }

  public function load(string $type, string $name, ?string $only = null): string {
    return $this->resolver()->resolve($type, $name, $only);
  }

  public function klass(string $type, string $name): string {
    return $this->load($type, $name);
  }

  public function make(string $type, string $name, ?string $only = null): object {
    $key = ($only !== null ? "{$only}/" : '') . "{$type}:{$name}";

    if (isset($this->made[$key])) {
      return $this->made[$key];
    }

    $fqcn = $this->load($type, $name, $only);
    $obj  = new $fqcn();

    if ($obj instanceof OgAware) {
      $obj->setOg($this);
    }

    return $this->made[$key] = $obj;
  }

  public function __get(string $name): object {
    return $name === 'db' ? $this->db() : $this->sugar($name);
  }

  public function __call(string $name, array $args): mixed {
    $target = $this->sugar($name);
    return $args ? $target(...$args) : $target;
  }

  private function sugar(string $name): object {
    $made = $this->made["helper:{$name}"] ?? $this->made["service:{$name}"] ?? null;
    if ($made !== null) {
      return $made;
    }
    $r = $this->resolver();
    return !$r->exists('helper', $name) && $r->exists('service', $name)
      ? $this->service($name)
      : $this->helper($name);
  }

  public function helper(string $name)    : object { return $this->make('helper', $name); }
  public function service(string $name)   : object { return $this->make('service', $name); }
  public function handler(string $name)   : object { return $this->make('handler', $name); }
  public function controller(string $name): object { return $this->make('controller', $name); }
  public function model(string $name)     : object { return $this->make('model', $name); }

  public function loadModel(string $name): string { return $this->load('model', $name); }

  public function made(): array {
    return array_keys($this->made);
  }

  private function resolver(): OgResolver {
    if ($this->resolver === null) {
      require_once self::framework('core/OgAware.php');
      require_once self::framework('core/OgResolver.php');
      $this->resolver = new OgResolver($this);
    }
    return $this->resolver;
  }

  public function resolverTypes(): array {
    return $this->resolver()::types();
  }

  public function config(string $key, mixed $default = null): mixed {
    return $this->conf()->get($key, $default);
  }

  public function conf(): OgConfig {
    if ($this->config === null) {
      require_once self::framework('core/OgConfig.php');
      $this->config = new OgConfig($this);
    }
    return $this->config;
  }

  public function useDb(OgDb $db): void {
    $this->db = $this->withUserTz($db);
  }

  public function db(): OgDb {
    if ($this->db === null) {
      require_once self::framework('db/OgDb.php');
      $this->db = $this->withUserTz(new OgDb($this));
    }
    return $this->db;
  }

  private function withUserTz(OgDb $db): OgDb {
    try {
      $db->setTimezone($this->date->userTimezone());
    } catch (\Throwable $e) {
    }
    return $db;
  }

  public function migrator(?OgDb $db = null): OgMigrator {
    require_once self::framework('db/OgMigrator.php');
    return new OgMigrator($this, $db);
  }

  public function dbFor(array $config): OgDb {
    require_once self::framework('db/OgDb.php');
    return $this->withUserTz(new OgDb($this, $config));
  }

  public function router(): OgRouter {
    if ($this->router === null) {
      require_once self::framework('core/OgRequest.php');
      require_once self::framework('core/OgResponse.php');
      require_once self::framework('core/OgRouter.php');
      $this->router = new OgRouter($this);
    }
    return $this->router;
  }

  public function request(?object $wpRequest = null): OgRequest {
    if ($this->request === null || ($wpRequest !== null && !$this->requestFromWp)) {
      require_once self::framework('core/OgRequest.php');
      $this->request = $wpRequest !== null
        ? OgRequest::fromWp($wpRequest)
        : OgRequest::fromGlobals();
      $this->requestFromWp = $wpRequest !== null;
    }
    return $this->request;
  }

  public function loadRoutes(): OgRouter {
    $router = $this->router();

    if ($this->routesLoaded) {
      return $router;
    }
    $this->routesLoaded = true;

    $files = [];

    $fwRoutes = self::framework('routes');
    foreach (glob($fwRoutes . '/*.php') ?: [] as $f) {
      $files[] = $f;
    }
    if (self::isDev()) {
      foreach (glob($fwRoutes . '/dev/*.php') ?: [] as $f) {
        $files[] = $f;
      }
    }

    $this->collectRoutes($this->middleDir(), $files);

    $this->collectRoutes($this->appDir(), $files);

    foreach ($this->activeExtensions() as $ext) {
      $this->collectRoutes($this->appDir("extensions/{$ext}"), $files);
    }

    if (self::isWordPress() && class_exists('OgWp')) {
      foreach (OgWp::addons($this) as $addon) {
        if ($addon['dir'] !== '' && is_dir($addon['dir'])) {
          $this->collectRoutes(self::join($addon['dir'], 'backend'), $files);
        }
      }
    }

    $load = static function (OgRouter $router, Og $og, string $file) {
      require $file;
    };
    foreach ($files as $file) {
      $load($router, $this, $file);
    }

    return $router;
  }

  public function activeExtensions(): array {
    if ($this->activeExtensions !== null) {
      return $this->activeExtensions;
    }
    $index = $this->appDir('extensions.php');
    $list  = is_file($index) ? (array) require $index : [];
    return $this->activeExtensions = array_values(array_filter(array_map('strval', $list)));
  }

  private function collectRoutes(string $layerDir, array &$files): void {
    if (is_file($single = self::join($layerDir, 'routes.php'))) {
      $files[] = $single;
    }
    if (is_dir($dir = self::join($layerDir, 'routes'))) {
      $found = glob($dir . '/*.php') ?: [];
      sort($found);
      $files = array_merge($files, $found);
    }
  }

  public static function env(): string {
    if (self::$env !== null) {
      return self::$env;
    }

    $raw = match (true) {
      defined('OG_ENV')                        => (string) constant('OG_ENV'),
      (bool) getenv('OG_ENV')                  => (string) getenv('OG_ENV'),
      function_exists('wp_get_environment_type') => wp_get_environment_type(),
      PHP_SAPI === 'cli'                       => throw new \RuntimeException(
        'OG_ENV no declarado en consola: no se asume entorno. Usa OG_ENV=development para local '
        . 'u OG_ENV=production para operar producción A PROPÓSITO (putenv o define antes del require).'
      ),
      default                                  => 'production',
    };

    $env = strtolower(trim($raw));
    $env = $env === 'local' ? 'development' : $env;

    if (!in_array($env, ['development', 'staging', 'production'], true)) {
      self::devWarning('Og::env', "Entorno desconocido '{$raw}'. Se asume 'production'.");
      $env = 'production';
    }

    return self::$env = $env;
  }

  public static function isDev(): bool        { return self::env() === 'development'; }
  public static function isProduction(): bool { return self::env() === 'production'; }

  public static function devWarning(string $where, string $message): void {
    _doing_it_wrong(esc_html($where), esc_html($message), '');
  }

  public static function debug(): bool {
    if (self::$debug !== null) {
      return self::$debug;
    }

    return self::$debug = match (true) {
      defined('OG_DEBUG')       => (bool) constant('OG_DEBUG'),
      getenv('OG_DEBUG') !== false => filter_var(getenv('OG_DEBUG'), FILTER_VALIDATE_BOOLEAN),
      defined('WP_DEBUG')       => (bool) constant('WP_DEBUG'),
      default                   => false,
    };
  }

  public static function isWordPress(): bool {
    return OG_Loader::isWordPress();
  }

  public static function all(): array { return self::$instances; }

  private static function normalize(string $path): string {
    return rtrim(str_replace('\\', '/', $path), '/');
  }

  private static function join(string $base, string $sub): string {
    $sub = trim($sub, '/');
    return $sub === '' ? $base : $base . '/' . $sub;
  }

  private function __clone() {}
  public function __wakeup() { throw new RuntimeException('Og no es serializable.'); }
}

