<?php

defined('ABSPATH') || exit;

final class OgFarewell {

  private const ENDPOINT = 'https://api.onlygrow.co/v1/farewell';
  private const ACTION   = 'onlygrow_farewell';
  private const REASONS  = ['temporary', 'not_working', 'missing_feature', 'too_complex', 'slow', 'better_plugin', 'other'];
  private const ASK      = ['not_working', 'missing_feature', 'too_complex', 'slow', 'better_plugin', 'other'];

  private static array $plugins = [];
  private static bool $booted = false;

  public static function boot(Og $og, string $file): void {
    if (!is_admin()) {
      return;
    }
    self::$plugins[$og->slug()] = ['og' => $og, 'file' => $file, 'basename' => plugin_basename($file)];
    if (!self::$booted) {
      self::$booted = true;
      add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
      add_action('wp_ajax_' . self::ACTION, [self::class, 'ajax']);
    }
  }

  public static function enqueue(string $hook): void {
    if ($hook !== 'plugins.php' || !self::$plugins || !current_user_can('activate_plugins')) {
      return;
    }
    $first = reset(self::$plugins);
    $base  = plugins_url('public/framework/wp/', $first['file']);
    $ver   = Og::frameworkVersion();
    wp_enqueue_style('onlygrow-farewell', $base . 'farewell.css', [], $ver);
    wp_enqueue_script('onlygrow-farewell', $base . 'farewell.js', [], $ver, ['in_footer' => true]);
    wp_add_inline_script('onlygrow-farewell', 'window.onlygrowFarewell = ' . wp_json_encode(self::data($first['og'])) . ';', 'before');
  }

  private static function data(Og $og): array {
    if (!function_exists('get_plugins')) {
      require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $all     = get_plugins();
    $plugins = [];
    foreach (self::$plugins as $slug => $p) {
      $name = (string) ($all[$p['basename']]['Name'] ?? $slug);
      $plugins[$p['basename']] = ['slug' => $slug, 'name' => trim((string) preg_split('/\s+[–—-]\s+/u', $name)[0])];
    }
    $lang = $og->lang;
    $prev = $lang->locale();
    $lang->setLocale(str_starts_with(get_user_locale(), 'es') ? 'es' : 'en');
    $t = static fn (string $k): string => $lang->get('core.farewell.' . $k);
    $reasons = array_map(static fn (string $r) => ['id' => $r, 'label' => $t('reason_' . $r), 'ask' => in_array($r, self::ASK, true) ? $t('ask_' . $r) : null], self::REASONS);
    $texts = ['title' => $t('title'), 'intro' => $t('intro'), 'sent' => $t('sent'), 'skip' => $t('skip'),
      'send' => $t('send'), 'sending' => $t('sending'), 'pick' => $t('pick'), 'close' => $t('close')];
    $lang->setLocale($prev);
    return ['ajax' => admin_url('admin-ajax.php'), 'action' => self::ACTION, 'nonce' => wp_create_nonce(self::ACTION),
      'plugins' => $plugins, 'reasons' => $reasons, 't' => $texts];
  }

  public static function ajax(): void {
    check_ajax_referer(self::ACTION, 'nonce');
    if (!current_user_can('activate_plugins')) {
      wp_send_json_error(['error' => 'forbidden'], 403);
    }
    $slug   = isset($_POST['plugin']) ? sanitize_key(wp_unslash($_POST['plugin'])) : '';
    $reason = isset($_POST['reason']) ? sanitize_key(wp_unslash($_POST['reason'])) : '';
    if (!isset(self::$plugins[$slug]) || !in_array($reason, self::REASONS, true)) {
      wp_send_json_error(['error' => 'invalid'], 400);
    }
    $details = isset($_POST['details']) ? mb_substr(sanitize_textarea_field(wp_unslash($_POST['details'])), 0, 1000) : '';
    $res     = wp_remote_post(self::endpoint(), ['timeout' => 5, 'user-agent' => 'OnlyGrow/1.0', 'headers' => ['Content-Type' => 'application/json'],
      'body' => wp_json_encode(self::payload($slug, $reason, $details))]);
    $ok = !is_wp_error($res) && (int) wp_remote_retrieve_response_code($res) === 200;
    wp_send_json_success(['sent' => $ok]);
  }

  private static function payload(string $slug, string $reason, string $details): array {
    if (!function_exists('get_plugins')) {
      require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $all       = get_plugins();
    $head      = $all[self::$plugins[$slug]['basename']] ?? [];
    $history   = OgCensus::history($slug);
    $consented = OgWp::consented();
    return [
      'plugin'         => $slug,
      'version'        => (string) ($head['Version'] ?? ''),
      'reason'         => $reason,
      'details'        => $details,
      'installed_at'   => $history['installed_at'],
      'events'         => $history['events'],
      'deactivated_at' => gmdate('Y-m-d H:i:s'),
      'site_type'      => OgCensus::siteType(),
      'home_url'       => home_url('/'),
      'competitors'    => self::competitors(self::$plugins[$slug]['og'], $all),
      'site_key'       => $consented ? $history['site_key'] : null,
      'wp'             => get_bloginfo('version'),
      'php'            => PHP_VERSION,
      'locale'         => get_user_locale(),
    ];
  }

  private static function competitors(Og $og, array $all): array {
    $path = $og->appDir('config/import-from-other-plugins.json');
    $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;   // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local JSON file shipped with the plugin
    $slugs = [];
    foreach ((array) ($data['plugins'] ?? []) as $entry) {
      foreach ((array) ($entry['plugins'] ?? []) as $s) {
        $slugs[(string) $s] = true;
      }
    }
    $out = [];
    foreach ($all as $file => $head) {
      $dir = dirname($file);
      if (isset($slugs[$dir])) {
        $out[] = ['slug' => $dir, 'version' => (string) ($head['Version'] ?? ''), 'active' => is_plugin_active($file)];
      }
    }
    return $out;
  }

  private static function endpoint(): string {
    return defined('ONLYGROW_API') && is_string(ONLYGROW_API) && ONLYGROW_API !== '' ? rtrim(ONLYGROW_API, '/') . '/v1/farewell' : self::ENDPOINT;
  }
}

