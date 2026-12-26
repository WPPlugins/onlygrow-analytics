<?php

defined('ABSPATH') || exit;

final class OgWp {

  public static function serve(Og $og, ?string $file = null): void {
    $slug = $og->slug();

    $file ??= $og->dir($slug . '.php');
    require_once __DIR__ . '/OgCensus.php';
    OgCensus::boot($slug);
    require_once __DIR__ . '/OgFarewell.php';
    OgFarewell::boot($og, $file);
    self::migrateIfChanged($og, $file);
    self::migrateAfterUpdate($file);

    add_action('rest_api_init', static function () use ($og) {
      register_rest_route($og->restNamespace(), '/(?P<route>.*)', [
        'methods'  => 'GET, POST, PUT, PATCH, DELETE',
        'callback' => static function (object $req) use ($og) {
          $response = $og->loadRoutes()->handle($og->request($req));
          return self::toWp($response);
        },
        'permission_callback' => '__return_true',
      ]);
    });
  }

  public static function addons(Og $og): array {
    $hook = str_replace('-', '_', $og->slug()) . '_addons';
    $raw  = apply_filters($hook, []);   // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- el nombre lleva el prefijo del slug del plugin
    $out  = [];
    foreach (is_array($raw) ? $raw : [] as $slug => $a) {
      if (!is_string($slug) || !preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $slug) || !is_array($a) || empty($a['url']) || !is_string($a['url'])) {
        continue;
      }
      $out[$slug] = ['url' => esc_url_raw($a['url']), 'version' => preg_replace('/[^0-9A-Za-z.\-]/', '', (string) ($a['version'] ?? '')),
                     'dir' => is_string($a['dir'] ?? null) ? $a['dir'] : ''];
    }
    return $out;
  }

  public static function frontend(Og $og, string $appUrl, string $version): array {
    $addons = self::addons($og);
    $paths  = ['app' => $appUrl];
    if ($addons) {
      $paths['extensions'] = array_map(static fn (array $a) => $a['url'], $addons);
      $version .= '_' . implode('.', array_map(static fn (string $s, array $a) => $s . '-' . $a['version'], array_keys($addons), $addons));
    }
    return ['paths' => $paths, 'version' => $version, 'site' => self::site(), 'consent' => self::consent(), 'consent_text' => self::CONSENT_TEXT];
  }

  public const SITE_OPTION = 'onlygrow_site';

  public const SITE_TYPES = [
    'agency' => 'agency', 'store' => 'store', 'local' => 'services', 'digital' => 'store', 'company' => 'services',
    'blog' => 'blog', 'restaurant' => 'services', 'personal' => 'personal', 'nonprofit' => 'nonprofit',
  ];

  public const ECOMMERCE_PLUGINS = [
    'woocommerce', 'easy-digital-downloads', 'easy-digital-downloads-pro', 'surecart', 'memberpress',
    'paid-memberships-pro', 'ecwid-shopping-cart', 'bigcommerce', 'wp-easycart', 'wp-e-commerce', 'shopp',
    'jigoshop', 'wp-simple-pay', 'lifterlms', 'restrict-content-pro', 'give',
  ];

  public static function site(): ?array {
    $raw  = get_option(self::SITE_OPTION, '');
    $site = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
    return is_array($site) && isset(self::SITE_TYPES[$site['type'] ?? '']) ? $site : null;
  }

  public static function ecommerce(): array {
    $active = (array) get_option('active_plugins', []);
    if (is_multisite()) {
      $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
    }
    $dirs = array_map(static fn ($p) => strtok((string) $p, '/'), $active);
    return array_values(array_intersect(self::ECOMMERCE_PLUGINS, $dirs));
  }

  public static function saveSite(string $type, string $by): ?array {
    if (!isset(self::SITE_TYPES[$type])) {
      return null;
    }
    $shops = self::ecommerce();
    $site  = ['type' => $type, 'group' => self::SITE_TYPES[$type], 'ecommerce' => (bool) $shops, 'ecommerce_plugins' => $shops,
      'set_at' => gmdate('Y-m-d H:i:s'), 'set_by' => sanitize_key($by)];
    update_option(self::SITE_OPTION, wp_json_encode($site), true);
    return $site;
  }

  public const CONSENT_OPTION = 'onlygrow_consent';

  public const CONSENT_VERSION = 1;

  public const CONSENT_TEXT = 2;

  public static function consent(): ?array {
    $raw = get_option(self::CONSENT_OPTION, '');
    $c   = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
    return is_array($c) && in_array($c['state'] ?? '', ['yes', 'no'], true) && (int) ($c['v'] ?? 0) >= self::CONSENT_VERSION ? $c : null;
  }

  public static function consented(): bool {
    return (self::consent()['state'] ?? '') === 'yes';
  }

  public static function saveConsent(string $state, string $by, string $where): ?array {
    if (!in_array($state, ['yes', 'no'], true)) {
      return null;
    }
    $c = ['state' => $state, 'v' => self::CONSENT_TEXT, 'at' => gmdate('Y-m-d H:i:s'), 'by' => sanitize_key($by),
      'where' => substr(sanitize_key($where), 0, 30)];
    update_option(self::CONSENT_OPTION, wp_json_encode($c), true);
    OgCensus::decided($state, $c['where']);
    return $c;
  }

  private const LOCK = 'onlygrow_og_migrating';

  private const LOCK_TTL = 600;

  private static function migrateIfChanged(Og $og, string $file): void {
    $option  = str_replace('-', '_', $og->slug()) . '_og_schema';
    $headers = is_readable($file) ? get_file_data($file, ['version' => 'Version'], 'plugin') : [];
    $sign    = Og::frameworkVersion() . '|' . ($headers['version'] ?? '');

    self::noticeIfFailed($og);
    if (get_option($option) === $sign) {
      return;
    }
    OgCensus::track($og->slug(), (string) ($headers['version'] ?? ''));

    if (!add_option(self::LOCK, ['at' => time()], '', false)) {
      $lock = get_option(self::LOCK);
      if (time() - (int) ($lock['at'] ?? 0) > self::LOCK_TTL) {
        delete_option(self::LOCK);
      }
      return;
    }

    try {
      $result = $og->migrator()->run();
      update_option($option, $sign, true);
      delete_option(self::LOCK);
      if ($result['executed'] > 0) {
        $og->log->info('migraciones aplicadas al activar/actualizar', [
          'sign' => $sign,
          'ran'  => $result['ran'],
        ], ['layer' => 'framework', 'module' => 'migrator']);
      }
    } catch (Throwable $e) {
      update_option(self::LOCK, ['at' => time(), 'slug' => $og->slug(), 'error' => $e->getMessage()], false);
      $og->log->error('fallo al migrar al activar/actualizar: ' . $e->getMessage(), [
        'sign' => $sign,
      ], ['layer' => 'framework', 'module' => 'migrator']);
    }
  }

  private static function migrateAfterUpdate(string $file): void {
    $base = plugin_basename($file);
    add_action('upgrader_process_complete', static function ($upgrader, $extra) use ($base) {
      $extra = is_array($extra) ? $extra : [];
      if (($extra['type'] ?? '') !== 'plugin') {
        return;
      }
      $updated = array_merge((array) ($extra['plugins'] ?? []), isset($extra['plugin']) ? [(string) $extra['plugin']] : []);
      if (!in_array($base, $updated, true)) {
        return;
      }
      wp_remote_post(admin_url('admin-ajax.php'), [
        'blocking'  => false,
        'timeout'   => 0.01,
        'body'      => ['action' => 'onlygrow_og_migrate'],
        'sslverify' => apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter, the same one spawn_cron() uses for loopback requests.
      ]);
    }, 10, 2);
  }

  private static function noticeIfFailed(Og $og): void {
    if (!is_admin()) {
      return;
    }
    add_action('admin_notices', static function () use ($og) {
      $lock = get_option(self::LOCK);
      if (empty($lock['error']) || ($lock['slug'] ?? '') !== $og->slug() || !current_user_can('manage_options')) {
        return;
      }
      $text = $og->lang->get('core.migration_failed', ['plugin' => $og->slug(), 'error' => $lock['error']]);
      echo '<div class="notice notice-error"><p>' . esc_html($text) . '</p></div>';
    });
  }

  private static function toWp(OgResponse $response): WP_REST_Response {
    $wp = new WP_REST_Response($response->getBody(), $response->getStatus());
    foreach ($response->getHeaders() as $name => $value) {
      $wp->header($name, $value);
    }
    return $wp;
  }
}

