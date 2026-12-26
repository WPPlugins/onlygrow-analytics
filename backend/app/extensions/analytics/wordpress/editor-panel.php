<?php

defined('ABSPATH') || exit;

function onlygrow_analytics_post_panel_on(Og $instance, string $type): bool {
  return $type !== '' && is_post_type_viewable($type) && onlygrow_analytics_can_read()
    && (bool) $instance->helper('analytics:settings')->get('editor_panel');
}

function onlygrow_analytics_post_panel_assets(Og $instance, array $og, string $script, array $deps = []): void {
  $version = get_file_data($og['file'], ['version' => 'Version'], 'plugin')['version'];
  $url     = static fn (string $path) => plugins_url('public/app/extensions/analytics/assets/' . $path, $og['file']);

  wp_enqueue_style('og-analytics-bars3d', $url('css/charts/bars3d.css'), [], $version);
  wp_enqueue_style('og-analytics-post-panel', $url('css/wp-editor/post-panel.css'), ['og-analytics-bars3d'], $version);
  wp_enqueue_script('og-analytics-bars3d', $url('js/charts/bars3d.js'), [], $version, ['in_footer' => true]);
  wp_enqueue_script('og-analytics-visits-chart', $url('js/dashboard/visits-chart.js'), ['og-analytics-bars3d'], $version, ['in_footer' => true]);
  wp_enqueue_script('og-analytics-post-chart', $url('js/wp-editor/post-chart.js'), ['og-analytics-visits-chart'], $version, ['in_footer' => true]);
  $handle = 'og-analytics-' . basename($script, '.js');
  wp_enqueue_script($handle, $url('js/wp-editor/' . $script), array_merge(['og-analytics-post-chart'], $deps), $version, ['in_footer' => true]);
  wp_add_inline_script('og-analytics-post-chart', 'window.ogAnalyticsPostPanel = ' . wp_json_encode([
    'api'    => trailingslashit(rest_url($instance->restNamespace())),
    'nonce'  => wp_create_nonce('wp_rest'),
    'locale' => str_starts_with(get_user_locale(), 'es') ? 'es' : 'en',
    'open'   => admin_url('admin.php?page=' . $instance->slug()),
    't'      => [
      'title'  => __('OG Analytics', 'onlygrow-analytics'),
      'views'  => __('Page views', 'onlygrow-analytics'),
      'visits' => __('Visits', 'onlygrow-analytics'),
      'first'  => __('First-time visitors', 'onlygrow-analytics'),
      'today'  => __('Today', 'onlygrow-analytics'),
      /* translators: %s: number of page views of this post since it was first tracked. */
      'total'  => __('%s views in total', 'onlygrow-analytics'),
      'days'   => __('Last 15 days', 'onlygrow-analytics'),
      'open'   => __('Open dashboard', 'onlygrow-analytics'),
      'empty'  => __('No views yet. Once the post is published and visited, its chart shows up here.', 'onlygrow-analytics'),
      'error'  => __('The chart could not be loaded. Try again in a moment.', 'onlygrow-analytics'),
    ],
  ]) . ';', 'before');
}

add_action('enqueue_block_editor_assets', static function () use ($instance, $og) {
  $screen = function_exists('get_current_screen') ? get_current_screen() : null;
  if (!onlygrow_analytics_post_panel_on($instance, $screen && $screen->post_type ? (string) $screen->post_type : '')) {
    return;
  }
  onlygrow_analytics_post_panel_assets($instance, $og, 'post-panel.js',
    ['wp-plugins', 'wp-element', 'wp-data', 'wp-dom-ready', 'wp-editor', 'wp-edit-post']);
});

add_action('add_meta_boxes', static function (string $type, $post) use ($instance, $og) {
  if (!$post instanceof WP_Post || !onlygrow_analytics_post_panel_on($instance, $type)
    || (function_exists('use_block_editor_for_post') && use_block_editor_for_post($post))) {
    return;
  }
  add_meta_box('onlygrow-analytics-stats', __('OG Analytics', 'onlygrow-analytics'), static function (WP_Post $p) use ($instance) {
    printf(
      '<div class="og-analytics-app oga-pp is-loading" data-oga-classic-panel data-post="%1$d"><p class="oga-pp-total" data-oga-pp-total></p>'
      . '<div data-oga-pp-body></div><a class="oga-pp-open" href="%2$s">%3$s →</a></div>',
      (int) $p->ID,
      esc_url(admin_url('admin.php?page=' . $instance->slug())),
      esc_html__('Open dashboard', 'onlygrow-analytics')
    );
  }, $type, 'side', 'default');
  onlygrow_analytics_post_panel_assets($instance, $og, 'classic-panel.js');
}, 10, 2);

