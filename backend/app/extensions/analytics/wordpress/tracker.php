<?php

defined('ABSPATH') || exit;

add_action('admin_init', static function () use ($instance, $og) {
  if (!wp_doing_ajax() && current_user_can('activate_plugins')) {
    $instance->helper('analytics:endpoint')->ensure();
    $instance->helper('analytics:ghost')->ensure($og['file']);
    $instance->helper('analytics:journey')->installedAt();
  }
});

add_action('wp_enqueue_scripts', static function () use ($instance, $og) {
  $settings = $instance->helper('analytics:settings');
  if (is_admin() || is_preview() || is_feed()) {
    return;
  }
  if ($settings->get('tracking_paused')) {
    return;
  }
  $types = (array) $settings->get('exclude_post_types');
  if ($types && (is_singular($types) || is_post_type_archive($types))) {
    return;
  }
  if (is_user_logged_in()) {
    $user     = wp_get_current_user();
    $excluded = (bool) array_intersect((array) $user->roles, (array) $settings->get('exclude_roles'));
    $excluded = (bool) apply_filters('onlygrow_analytics_exclude_user', $excluded, $user);
    if ($excluded || !$settings->get('count_logged_in')) {
      $js = apply_filters('onlygrow_analytics_mark_browser', (bool) $settings->get('ignore_browser'), $excluded)
        ? "try{localStorage.setItem('og_analytics_ignore','1')}catch(e){}"
        : "try{localStorage.removeItem('og_analytics_ignore')}catch(e){}";
      wp_register_script('og-analytics-ignore', false, [], null, ['in_footer' => true]);   // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- inline-only handle, nothing is downloaded.
      wp_enqueue_script('og-analytics-ignore');
      wp_add_inline_script('og-analytics-ignore', $js);
      return;
    }
  }

  $version  = get_file_data($og['file'], ['version' => 'Version'], 'plugin')['version'];
  $ghost  = $instance->helper('analytics:ghost');
  $handle = $ghost->enabled() ? 'og-' . $ghost->key() : 'og-analytics-tracker';
  $state  = $ghost->stateFile();

  wp_register_script(
    $handle,
    $ghost->scriptUrl($og['file'], 'public/app/analytics/js/tracker'),
    [],
    $version,
    ['in_footer' => true, 'strategy' => 'defer']
  );
  wp_add_inline_script($handle, 'window.OnlyGrowAnalytics = window.OnlyGrowAnalytics || {_q: [], '
    . 'track: function (t, d) { this._q.push([t, d]); }, '
    . "plugin: function (s, a, d) { this._q.push(['_plugin', s, a, d || {}]); }};", 'before');
  wp_add_inline_script($handle, 'window.ogAnalyticsConfig = ' . wp_json_encode([
    'collectUrl'        => $instance->helper('analytics:endpoint')->url(),
    'processUrl'        => admin_url('admin-ajax.php'),
    'stateUrl'          => $state ? $state[1] : onlygrow_analytics_uploads_url($instance->uploads($instance->load('handler', 'analytics:processor')::PUBLIC_STATE)),
    'fingerprint'       => (bool) $settings->get('fingerprint'),
    'fpUrl'             => $settings->get('fingerprint') ? $ghost->scriptUrl($og['file'], 'public/app/analytics/js/tracker-fp') : '',
    'sessionDuration'   => (int) $settings->get('session_duration_ms'),
    'heartbeatInterval' => (int) $settings->get('heartbeat_interval_ms'),
    'processCheck'      => (int) $settings->get('process_check_ms'),
    'instant'           => current_user_can('edit_posts'),
    'user'              => is_user_logged_in() ? onlygrow_analytics_signed_user($instance) : null,
    'unignore'          => is_user_logged_in(),
    'is404'             => is_404(),
    'behavior'          => (bool) apply_filters('onlygrow_analytics_track_behavior', false),
  ]) . ';', 'before');
  wp_enqueue_script($handle);

  $ids  = [$handle . '-js', $handle . '-js-before', 'og-analytics-ignore-js-after'];
  $mark = static function (array $attrs) use ($ids): array {
    if (isset($attrs['id']) && in_array($attrs['id'], $ids, true)) {
      $attrs['data-cfasync']     = 'false';
      $attrs['data-no-delay-js'] = true;
    }
    return $attrs;
  };
  add_filter('wp_script_attributes', $mark);
  add_filter('wp_inline_script_attributes', $mark);
});

