<?php
namespace OnlyGrow\Helpers\External;

defined('ABSPATH') || exit;

use Og;
use Throwable;

final class CachePurger {

  private const LOG = ['layer' => 'framework', 'module' => 'external-cache'];

  public function __construct(private readonly Og $og) {}

  public function active(): array {
    return array_values(array_map(static fn (array $p) => $p['name'], array_filter($this->catalog(), static fn (array $p) => ($p['on'])())));
  }

  public function purge(): array {
    $done = [];
    foreach ($this->catalog() as $slug => $p) {
      if (!($p['on'])()) {
        continue;
      }
      try {
        ($p['purge'])();
        $done[] = $p['name'];
      } catch (Throwable $e) {
        $this->og->log->warning("caché: no se pudo vaciar {$p['name']}", ['error' => $e->getMessage()], self::LOG);
      }
    }
    if ($done) {
      $this->og->log->info('caché vaciada', ['plugins' => $done], self::LOG);
    }
    return $done;
  }

  private function catalog(): array {
    if (!Og::isWordPress()) {
      return [];
    }
    $fn = static fn (string $f) => static fn () => function_exists($f);
    $cl = static fn (string $c) => static fn () => class_exists($c);
    return [
      'wp-rocket' => ['name' => 'WP Rocket', 'on' => $fn('rocket_clean_domain'),
        'purge' => static function () { rocket_clean_domain(); if (function_exists('rocket_clean_minify')) { rocket_clean_minify(); } }],
      'litespeed-cache' => ['name' => 'LiteSpeed Cache', 'on' => static fn () => defined('LSCWP_V'),
        'purge' => static fn () => do_action('litespeed_purge_all')], // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own public hook.
      'w3-total-cache' => ['name' => 'W3 Total Cache', 'on' => $fn('w3tc_flush_all'), 'purge' => static fn () => w3tc_flush_all()],
      'wp-super-cache' => ['name' => 'WP Super Cache', 'on' => $fn('wp_cache_clear_cache'), 'purge' => static fn () => wp_cache_clear_cache()],
      'wp-fastest-cache' => ['name' => 'WP Fastest Cache', 'on' => $cl('WpFastestCache'),
        'purge' => static fn () => do_action('wpfc_clear_all_cache', true)], // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Fastest Cache's own public hook.
      'wp-optimize' => ['name' => 'WP-Optimize', 'on' => $cl('WPO_Page_Cache'),
        'purge' => static function () {
          \WPO_Page_Cache::instance()->purge();
          if (class_exists('WP_Optimize_Minify_Cache_Functions')) { \WP_Optimize_Minify_Cache_Functions::purge(); }
        }],
      'jetpack-boost' => ['name' => 'Jetpack Boost', 'on' => static fn () => defined('JETPACK_BOOST_VERSION'),
        'purge' => static fn () => do_action('jetpack_boost_clear_page_cache_all')], // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Jetpack Boost's own public hook.
      'sg-cachepress' => ['name' => 'Speed Optimizer', 'on' => $fn('sg_cachepress_purge_everything'),
        'purge' => static fn () => sg_cachepress_purge_everything()],
      'breeze' => ['name' => 'Breeze', 'on' => $cl('Breeze_PurgeCache'),
        'purge' => static function () {
          \Breeze_PurgeCache::breeze_cache_flush(true, true, true);
          if (class_exists('Breeze_MinificationCache')) { \Breeze_MinificationCache::clear_minification(); }
        }],
      'hummingbird-performance' => ['name' => 'Hummingbird', 'on' => static fn () => defined('WPHB_VERSION'),
        'purge' => static fn () => do_action('wphb_clear_page_cache')], // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hummingbird's own public hook.
      'cache-enabler' => ['name' => 'Cache Enabler', 'on' => $cl('Cache_Enabler'), 'purge' => static fn () => \Cache_Enabler::clear_complete_cache()],
      'wp-cloudflare-page-cache' => ['name' => 'Super Page Cache', 'on' => static fn () => defined('SWCFPC_VERSION') || class_exists('SW_CLOUDFLARE_PAGECACHE'),
        'purge' => static fn () => do_action('swcfpc_purge_cache')], // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Super Page Cache's own public hook.
      'powered-cache' => ['name' => 'Powered Cache', 'on' => static fn () => defined('POWERED_CACHE_VERSION'),
        'purge' => static fn () => \PoweredCache\Utils\clean_site_cache_dir()],
      'comet-cache' => ['name' => 'Comet Cache', 'on' => $cl('comet_cache'), 'purge' => static fn () => \comet_cache::clear()],
      'autoptimize' => ['name' => 'Autoptimize', 'on' => $cl('autoptimizeCache'), 'purge' => static fn () => \autoptimizeCache::clearall()],
    ];
  }
}

/**
 * @doc-start
 * FILE: backend/framework/helpers/external/CachePurger.php
 * ROLE: Vaciar la caché de los plugins de caché activos (15), cada uno con su API pública. Papel cache:purger de
 *       og()->externalPlugin.
 * CORRE: cuando un plugin de la familia lo pide (OG Analytics: al retirar la dirección vieja del tracker, RetiredHelper::add).
 * INVARIANTES:
 *   - Cada línea del catálogo, probada en dev/cache-bench/purge.sh de OG Analytics. Una sin probar no entra.
 *   - Un fallo de un plugin ajeno se anota (warning) y se sigue con el resto.
 * TRAMPAS:
 *   - Los hooks de los demás no llevan nuestro prefijo: Plugin Check avisa; van justificados con phpcs:ignore.
 *   - Llamarlo desde una petición WEB: Jetpack Boost no carga su caché de página en WP-CLI. Breeze registra su acción solo en
 *     el admin: por eso sus clases van directas. W3 Total Cache CADUCA (renombra a _old) y sirve esa copia hasta 30 s.
 *   - Resultados de la prueba: plugins-wordpress/onlygrow-analytics/dev/cache-bench/purge-resultados.md (12 ✅, 3 sin copia).
 * @doc-end
 */
