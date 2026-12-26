<?php

defined('ABSPATH') || exit;

if (!function_exists('onlygrow_analytics_signed_user')) {
  function onlygrow_analytics_signed_user(Og $instance): array {
    require_once $instance->appDir('extensions/analytics/lib/Collector.php');
    $id = get_current_user_id();
    return ['id' => $id, 'sig' => \OnlygrowAnalytics\App\Analytics\Lib\Collector::userSignature($id, $instance->helper('analytics:settings')->userSecret())];
  }
}

if (!function_exists('onlygrow_analytics_can_read')) {
  function onlygrow_analytics_can_read(): bool {
    if (current_user_can('manage_options')) {
      return true;
    }
    static $roles = null;
    if ($roles === null) {
      $raw   = get_option('onlygrow_analytics_settings', '');
      $all   = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) $raw;
      $roles = array_map('strval', (array) ($all['view_roles'] ?? []));
    }
    $user = wp_get_current_user();
    return $roles && $user->exists() && array_intersect((array) $user->roles, $roles);
  }
}

if (!function_exists('onlygrow_analytics_can_manage')) {
  function onlygrow_analytics_can_manage(): bool {
    return current_user_can('manage_options');
  }
}

if (!function_exists('onlygrow_analytics_uploads_url')) {
  function onlygrow_analytics_uploads_url(string $path): string {
    $up = wp_upload_dir(null, false);
    return str_replace(wp_normalize_path($up['basedir']), $up['baseurl'], wp_normalize_path($path));
  }
}

if (!function_exists('onlygrow_analytics_script_url')) {
  function onlygrow_analytics_script_url(string $pluginFile, string $path): string {
    $min = (!defined('SCRIPT_DEBUG') || !SCRIPT_DEBUG) && is_file(plugin_dir_path($pluginFile) . $path . '.min.js');
    return plugins_url($path . ($min ? '.min.js' : '.js'), $pluginFile);
  }
}

