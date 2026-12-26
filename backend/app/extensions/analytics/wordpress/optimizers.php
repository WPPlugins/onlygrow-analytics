<?php

defined('ABSPATH') || exit;

function onlygrow_analytics_tracker_marks(Og $instance): array {
  $ghost = $instance->helper('analytics:ghost');
  return array_values(array_unique(array_merge(
    $ghost->enabled() ? ['og-' . $ghost->key() . '-js', '/' . $ghost->key() . '/'] : ['og-analytics-tracker-js'],
    ['og-analytics-ignore-js', $instance->slug() . '/public/app/analytics/js/']
  )));
}

add_filter('autoptimize_filter_js_exclude', static function ($exclude) use ($instance) {
  $marks = onlygrow_analytics_tracker_marks($instance);
  if (is_array($exclude)) {
    foreach ($marks as $m) {
      $exclude[$m] = '';
    }
    return $exclude;
  }
  $list = array_filter(array_map('trim', explode(',', (string) $exclude)));
  return implode(', ', array_unique(array_merge($list, $marks)));
}, 20);

add_filter('autoptimize_filter_js_consider_minified', static function ($paths) use ($instance) {
  $mine = array_values(array_filter(onlygrow_analytics_tracker_marks($instance), static fn ($m) => str_contains($m, '/')));
  return array_values(array_unique(array_merge(is_array($paths) ? $paths : [], $mine)));
}, 20);

function onlygrow_analytics_tracker_inline_marks(): array {
  return ['ogAnalyticsConfig', 'OnlyGrowAnalytics', 'og_analytics_ignore'];
}

$onlygrow_analytics_rocket_add = static fn (array $extra) => static fn ($list) => array_values(array_unique(array_merge(
  is_array($list) ? $list : (is_string($list) && $list !== '' ? explode('|', $list) : []), $extra)));
add_filter('rocket_delay_js_exclusions', static fn ($l) => $onlygrow_analytics_rocket_add(
  array_merge(onlygrow_analytics_tracker_marks($instance), onlygrow_analytics_tracker_inline_marks()))($l), 20);
add_filter('rocket_exclude_defer_js', static fn ($l) => $onlygrow_analytics_rocket_add(
  array_values(array_filter(onlygrow_analytics_tracker_marks($instance), static fn ($m) => str_contains($m, '/'))))($l), 20);
add_filter('rocket_exclude_js', static fn ($l) => $onlygrow_analytics_rocket_add(
  array_values(array_filter(onlygrow_analytics_tracker_marks($instance), static fn ($m) => str_contains($m, '/'))))($l), 20);
add_filter('rocket_defer_inline_exclusions', static fn ($l) => $onlygrow_analytics_rocket_add(onlygrow_analytics_tracker_inline_marks())($l), 20);
add_filter('rocket_excluded_inline_js_content', static fn ($l) => $onlygrow_analytics_rocket_add(onlygrow_analytics_tracker_inline_marks())($l), 20);

add_filter('wp-optimize-minify-default-exclusions', static function ($list) use ($instance) {
  $paths = array_values(array_filter(onlygrow_analytics_tracker_marks($instance), static fn ($m) => str_contains($m, '/')));
  return array_values(array_unique(array_merge(is_array($list) ? $list : [], $paths)));
}, 20);

add_filter('powered_cache_fo_excluded_js_files', static function ($files) use ($instance) {
  $paths = array_values(array_filter(onlygrow_analytics_tracker_marks($instance), static fn ($m) => str_contains($m, '/')));
  return array_values(array_unique(array_merge(is_array($files) ? $files : [], $paths)));
}, 20);

$onlygrow_analytics_sgo_ids = static fn () => array_values(array_filter(onlygrow_analytics_tracker_marks($instance), static fn ($m) => str_ends_with($m, '-js')));
add_filter('sgo_javascript_combine_excluded_inline_content', static fn ($l) => $onlygrow_analytics_rocket_add(onlygrow_analytics_tracker_inline_marks())($l), 20);
add_filter('sgo_javascript_combine_exclude_ids', static fn ($l) => $onlygrow_analytics_rocket_add($onlygrow_analytics_sgo_ids())($l), 20);
add_filter('sgo_javascript_combine_excluded_internal_paths', static fn ($l) => $onlygrow_analytics_rocket_add(
  array_values(array_filter(onlygrow_analytics_tracker_marks($instance), static fn ($m) => str_contains($m, '/'))))($l), 20);
$onlygrow_analytics_sgo_handles = static fn ($l) => $onlygrow_analytics_rocket_add(array_map(static fn ($id) => substr($id, 0, -3), $onlygrow_analytics_sgo_ids()))($l);
add_filter('sgo_js_minify_exclude', $onlygrow_analytics_sgo_handles, 20);
add_filter('sgo_js_async_exclude', $onlygrow_analytics_sgo_handles, 20);

