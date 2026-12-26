<?php
namespace OnlyGrow\Helpers\External;

defined('ABSPATH') || exit;

use Og;

final class JsOptimizer {

  private array $handles = [];
  private array $paths   = [];
  private array $inline  = [];
  private bool $hooked   = false;

  public function __construct(private readonly Og $og) {}

  public function exclude(array $what): void {
    $this->handles = array_values(array_unique(array_merge($this->handles, array_map('strval', (array) ($what['handles'] ?? [])))));
    $this->paths   = array_values(array_unique(array_merge($this->paths, array_map('strval', (array) ($what['paths'] ?? [])))));
    $this->inline  = array_values(array_unique(array_merge($this->inline, array_map('strval', (array) ($what['inline'] ?? [])))));
    if ($this->hooked || !Og::isWordPress()) {
      return;
    }
    $this->hooked = true;
    $this->hook();
  }

  private function marks(): array {
    return array_values(array_unique(array_merge(array_map(static fn ($h) => $h . '-js', $this->handles), $this->paths)));
  }

  private function hook(): void {
    $mark = function (array $attrs): array {
      $id = (string) ($attrs['id'] ?? '');
      foreach ($this->handles as $h) {
        if ($id === $h . '-js' || $id === $h . '-js-before' || $id === $h . '-js-after') {
          $attrs['data-cfasync']     = 'false';
          $attrs['data-no-delay-js'] = true;
          break;
        }
      }
      return $attrs;
    };
    add_filter('wp_script_attributes', $mark);
    add_filter('wp_inline_script_attributes', $mark);

    add_filter('autoptimize_filter_js_exclude', function ($exclude) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Autoptimize's own filter.
      $marks = array_merge($this->marks(), $this->inline);
      if (is_array($exclude)) {
        foreach ($marks as $m) {
          $exclude[$m] = '';
        }
        return $exclude;
      }
      $list = array_filter(array_map('trim', explode(',', (string) $exclude)));
      return implode(', ', array_unique(array_merge($list, $marks)));
    }, 20);
    add_filter('autoptimize_filter_js_consider_minified', fn ($paths) => $this->add($paths, $this->paths), 20); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Autoptimize's own filter.

    add_filter('rocket_delay_js_exclusions', fn ($l) => $this->add($l, array_merge($this->marks(), $this->inline)), 20); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Rocket's own filter.
    add_filter('rocket_exclude_defer_js', fn ($l) => $this->add($l, $this->paths), 20); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Rocket's own filter.
    add_filter('rocket_exclude_js', fn ($l) => $this->add($l, $this->paths), 20); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Rocket's own filter.
    add_filter('rocket_defer_inline_exclusions', fn ($l) => $this->add($l, $this->inline), 20); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Rocket's own filter.
    add_filter('rocket_excluded_inline_js_content', fn ($l) => $this->add($l, $this->inline), 20); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Rocket's own filter.

    add_filter('wp-optimize-minify-default-exclusions', fn ($l) => $this->add($l, $this->paths), 20); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- WP-Optimize's own filter.

    add_filter('powered_cache_fo_excluded_js_files', fn ($l) => $this->add($l, $this->paths), 20); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Powered Cache's own filter.

    add_filter('sgo_javascript_combine_excluded_inline_content', fn ($l) => $this->add($l, $this->inline), 20); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Speed Optimizer's own filter.
    add_filter('sgo_javascript_combine_exclude_ids', fn ($l) => $this->add($l, array_map(static fn ($h) => $h . '-js', $this->handles)), 20); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Speed Optimizer's own filter.
    add_filter('sgo_js_minify_exclude', fn ($l) => $this->add($l, $this->handles), 20); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Speed Optimizer's own filter.
    add_filter('sgo_js_async_exclude', fn ($l) => $this->add($l, $this->handles), 20); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Speed Optimizer's own filter.
  }

  private function add($list, array $extra): array {
    $base = is_array($list) ? $list : (is_string($list) && $list !== '' ? explode('|', $list) : []);
    return array_values(array_unique(array_merge($base, $extra)));
  }
}

