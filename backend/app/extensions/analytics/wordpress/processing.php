<?php

defined('ABSPATH') || exit;

$onlygrow_analytics_observe = static function () use ($instance) {
  if (!current_user_can('edit_posts')) {
    return;
  }
  $processor = $instance->handler('analytics:processor');
  if (time() - $processor->check()['last'] < (int) $instance->helper('analytics:settings')->get('admin_process_seconds')) {
    return;
  }
  add_action('shutdown', static function () use ($instance) {
    $detached = function_exists('fastcgi_finish_request') && fastcgi_finish_request();
    $instance->handler('analytics:processor')->run(false, $detached, true);
  }, 999);
};
add_action('admin_init', static function () use ($onlygrow_analytics_observe) {
  if (!wp_doing_ajax()) {
    $onlygrow_analytics_observe();
  }
});
add_action('onlygrow_analytics_observe', $onlygrow_analytics_observe);

$onlygrow_analytics_process = static function () use ($instance) {
  wp_send_json($instance->handler('analytics:processor')->run(false, true, current_user_can('edit_posts')));
};
add_action('wp_ajax_nopriv_onlygrow_analytics_process', $onlygrow_analytics_process);
add_action('wp_ajax_onlygrow_analytics_process', $onlygrow_analytics_process);

$onlygrow_analytics_track = static function () use ($instance) {
  require_once $instance->appDir('extensions/analytics/lib/Collector.php');
  $body   = \OnlygrowAnalytics\App\Analytics\Lib\Collector::body($_SERVER);
  $status = is_int($body) ? $body : $instance->handler('analytics:track')->receive($body, $_SERVER);
  status_header($status);
  exit;
};
add_action('wp_ajax_nopriv_onlygrow_analytics_track', $onlygrow_analytics_track);
add_action('wp_ajax_onlygrow_analytics_track', $onlygrow_analytics_track);

