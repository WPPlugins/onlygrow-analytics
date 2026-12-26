<?php

defined('ABSPATH') || exit;

final class OgCensus {

  public const OPTION = 'onlygrow_census';

  private const ENDPOINT = 'https://api.onlygrow.co/v1/ping';
  private const RETRY    = 3600;
  private const IP_EVERY = 2592000;
  private const MAX_QUEUE = 50;
  private const BEAT     = 86400;

  private const LOCAL = ['.test', '.local', '.localhost', '.example', '.invalid', '.lan', '.internal', '.home.arpa'];

  private static ?array $state = null;
  private static bool $changed = false;
  private static bool $urgent  = false;
  private static bool $booted  = false;
  private static ?string $ip   = null;
  private static string $leaving = '';
  private static array $tracking = [];

  public static function boot(string $slug): void {
    if (!self::$booted) {
      self::$booted = true;
      add_action('wp_loaded', [self::class, 'runTracking']);
      add_action('admin_init', [self::class, 'adminSeen']);
      add_action('activated_plugin', [self::class, 'onActivated']);
      add_action('deactivated_plugin', [self::class, 'onDeactivated']);
      add_action('shutdown', [self::class, 'flush'], 20);
    }
    $rec = self::state()['plugins'][$slug] ?? null;
    if ($rec !== null && empty($rec['a'])) {
      self::track($slug, (string) $rec['v']);
    }
  }

  public static function track(string $slug, string $version): void {
    self::$tracking[$slug] = $version;
  }

  public static function runTracking(): void {
    foreach (self::$tracking as $slug => $version) {
      $rec = self::state()['plugins'][$slug] ?? null;
      if ($rec === null) {
        $at    = self::installedAt($slug);
        $fresh = (int) strtotime($at . ' UTC') > time() - 86400;
        self::queue($fresh ? 'install' : 'first_seen', $slug, null, $version, $at);
        self::$state['plugins'][$slug] = ['v' => $version, 'at' => $at, 'a' => 1];
      } elseif ($rec['v'] !== $version) {
        self::queue('update', $slug, (string) $rec['v'], $version);
        self::$state['plugins'][$slug] = ['v' => $version, 'a' => 1] + $rec;
      } elseif (empty($rec['a'])) {
        self::queue('activate', $slug, null, $version);
        self::$state['plugins'][$slug]['a'] = 1;
      }
    }
    self::$tracking = [];
  }

  public static function onActivated(string $plugin): void {
    if (self::isFamily($plugin)) {
      self::$urgent = true;
    }
  }

  public static function onDeactivated(string $plugin): void {
    if (!self::isFamily($plugin)) {
      return;
    }
    $slug = dirname($plugin);
    $rec  = self::state()['plugins'][$slug] ?? null;
    self::queue('deactivate', $slug, $rec['v'] ?? null, null);
    if ($rec !== null) {
      self::$state['plugins'][$slug]['a'] = 0;
    }
    self::$urgent = true;
  }

  public static function decided(string $state, string $where): void {
    if ($state !== 'yes') {
      self::removeStatic();
      return;
    }
    self::queue('consent', null, $where, 'yes');
    self::$ip     = self::clientIp();
    self::$urgent = true;
  }

  public static function adminSeen(): void {
    $s = self::state();
    if (self::consentText() < 2 || time() - (int) $s['ip_at'] < self::IP_EVERY || !current_user_can('manage_options')) {
      return;
    }
    self::$ip = self::clientIp();
    if (self::$ip !== null) {
      self::$urgent = true;
    }
  }

  public static function uninstalled(string $slug): void {
    if (get_option(self::OPTION, '') === '') {
      return;
    }
    $rec = self::state()['plugins'][$slug] ?? null;
    self::queue('uninstall', $slug, $rec['v'] ?? null, null);
    unset(self::$state['plugins'][$slug]);
    self::$leaving = $slug;
    self::$urgent  = true;
    self::flush();
    if (!self::family()) {
      self::removeStatic();
      delete_option(self::OPTION);
      self::$state   = null;
      self::$changed = false;
    }
  }

  public static function history(string $slug): array {
    $s      = self::state();
    $events = array_values(array_filter($s['queue'], static fn (array $e) => ($e['slug'] ?? null) === $slug));
    return ['installed_at' => $s['plugins'][$slug]['at'] ?? null, 'site_key' => (string) $s['key'],
      'events' => array_map(static fn (array $e) => ['type' => $e['type'], 'at' => $e['at'], 'from' => $e['from'], 'to' => $e['to']], $events)];
  }

  public static function flush(): void {
    if (self::$tracking) {
      self::runTracking();
    }
    if (self::$changed) {
      self::save();
    }
    self::beat();
    $s = self::state();
    if ((!$s['queue'] && !self::$urgent) || !self::sendable() || (!self::$urgent && time() < (int) $s['retry'])) {
      return;
    }
    if (doing_action('shutdown')) {
      if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
      } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
      }
    }
    $family = self::family();
    self::writeStatic($family);
    $sent = self::$ip;
    $res  = wp_remote_post(self::ENDPOINT, ['timeout' => 5, 'user-agent' => 'OnlyGrow/1.0', 'headers' => ['Content-Type' => 'application/json'],
      'body' => wp_json_encode(self::payload($family))]);
    $ok = !is_wp_error($res) && (int) wp_remote_retrieve_response_code($res) === 200;
    self::$state['retry'] = $ok ? 0 : time() + self::RETRY;
    if ($ok) {
      self::$state['queue'] = [];
      self::$state['hash']  = self::hash($family);
      if ($sent !== null) {
        self::$state['ip_at'] = time();
      }
    }
    self::$ip      = null;
    self::$urgent  = false;
    self::$changed = true;
    self::save();
  }

  private static function beat(): void {
    $s = self::state();
    if (time() - (int) $s['static_at'] < self::BEAT || !self::sendable()) {
      return;
    }
    $family = self::family();
    self::writeStatic($family);
    if (self::hash($family) !== $s['hash']) {
      self::$urgent = true;
    }
    self::$changed = true;
  }

  private static function hash(array $family): string {
    return md5(wp_json_encode(array_map(static fn (array $p) => [$p['slug'], $p['version'], $p['active']], $family)));
  }

  private static function payload(array $family): array {
    $s    = self::state();
    $body = ['site_key' => $s['key'], 'home_url' => home_url('/'), 'multisite' => is_multisite(), 'network_subdomain' => is_multisite() && is_subdomain_install(),
      'consent_text' => self::consentText(), 'plugins' => $family, 'events' => $s['queue']];
    $file = self::staticFile();
    if ($file !== null) {
      $body['static_url'] = $file['url'];
    }
    if (self::$ip !== null && self::consentText() >= 2) {
      $body['admin_ip'] = self::$ip;
    }
    return $body;
  }

  private static function family(): array {
    if (!function_exists('get_plugins')) {
      require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $known = self::state()['plugins'];
    $out   = [];
    foreach (get_plugins() as $file => $head) {
      $slug = dirname($file);
      if (self::isFamily($file) && $slug !== self::$leaving) {
        $out[] = ['slug' => $slug, 'version' => (string) ($head['Version'] ?? ''), 'active' => is_plugin_active($file), 'installed_at' => $known[$slug]['at'] ?? null];
      }
    }
    return $out;
  }

  private static function isFamily(string $plugin): bool {
    return str_starts_with($plugin, 'onlygrow') && dirname($plugin) !== '.';
  }

  private static function installedAt(string $slug): string {
    try {
      $at = apply_filters('onlygrow_census_installed_at', null, $slug);
    } catch (Throwable $e) {
      $at = null;
    }
    return is_string($at) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $at) ? $at : gmdate('Y-m-d H:i:s');
  }

  private static function queue(string $type, ?string $slug, ?string $from, ?string $to, ?string $at = null): void {
    self::state();
    self::$state['queue'][] = ['uid' => bin2hex(random_bytes(8)), 'type' => $type, 'slug' => $slug, 'from' => $from, 'to' => $to, 'at' => $at ?? gmdate('Y-m-d H:i:s')];
    self::$state['queue']   = array_slice(self::$state['queue'], -self::MAX_QUEUE);
    self::$changed = true;
  }

  private static function state(): array {
    if (self::$state === null) {
      $raw = get_option(self::OPTION, '');
      $s   = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
      if (!is_array($s) || empty($s['key'])) {
        $s = ['key' => wp_generate_uuid4(), 'file' => bin2hex(random_bytes(12))];
        self::$changed = true;
      }
      self::$state = $s + ['plugins' => [], 'queue' => [], 'retry' => 0, 'ip_at' => 0, 'static_at' => 0, 'hash' => ''];
    }
    return self::$state;
  }

  private static function save(): void {
    update_option(self::OPTION, wp_json_encode(self::state()), true);
    self::$changed = false;
  }

  private static function consent(): array {
    $raw = get_option('onlygrow_consent', '');
    $c   = is_string($raw) ? json_decode($raw, true) : $raw;
    return is_array($c) ? $c : [];
  }

  private static function consentText(): int {
    $c = self::consent();
    return ($c['state'] ?? '') === 'yes' ? (int) ($c['v'] ?? 1) : 0;
  }

  private static function sendable(): bool {
    return self::consentText() > 0 && self::isRealSite();
  }

  private static function isRealSite(): bool {
    if (defined('ONLYGROW_CENSUS_FORCE') && ONLYGROW_CENSUS_FORCE) {
      return true;
    }
    return self::siteType() === 'live';
  }

  public static function siteType(): string {
    $host = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
    if ($host === '' || !str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP) !== false) {
      return 'local';
    }
    foreach (self::LOCAL as $end) {
      if (str_ends_with($host, $end)) {
        return 'local';
      }
    }
    return wp_get_environment_type() === 'production' ? 'live' : 'staging';
  }

  public static function sharedHost(): string {
    return self::consentText() > 0 ? strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST)) : '';
  }

  private static function staticFile(): ?array {
    $up = wp_upload_dir(null, false);
    if (!empty($up['error'])) {
      return null;
    }
    $name = 'onlygrow/census-' . self::state()['file'] . '.json';
    return ['path' => $up['basedir'] . '/' . $name, 'url' => $up['baseurl'] . '/' . $name];
  }

  private static function writeStatic(array $family): void {
    $file = self::staticFile();
    if ($file === null || !wp_mkdir_p(dirname($file['path']))) {
      return;
    }
    $plugins = array_map(static fn (array $p) => ['slug' => $p['slug'], 'version' => $p['version'], 'active' => $p['active']], $family);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- own JSON file in uploads; WP_Filesystem may ask for credentials
    file_put_contents($file['path'], wp_json_encode(['site_key' => self::state()['key'], 'plugins' => $plugins, 'seen_at' => gmdate('Y-m-d H:i:s')]));
    self::$state['static_at'] = time();
  }

  private static function removeStatic(): void {
    $file = self::staticFile();
    if ($file !== null && is_file($file['path'])) {
      wp_delete_file($file['path']);
    }
  }

  private static function clientIp(): ?string {
    $server = static fn (string $k): string => isset($_SERVER[$k]) ? sanitize_text_field(wp_unslash($_SERVER[$k])) : '';
    $public = static fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    $cf     = $server('HTTP_CF_CONNECTING_IP');
    if ($public($cf)) {
      return $cf;
    }
    $remote = $server('REMOTE_ADDR');
    if ($public($remote)) {
      return $remote;
    }
    foreach (explode(',', $server('HTTP_X_FORWARDED_FOR')) as $ip) {
      if ($public(trim($ip))) {
        return trim($ip);
      }
    }
    return null;
  }
}

