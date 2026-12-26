<?php

defined('WP_UNINSTALL_PLUGIN') || exit;

function onlygrow_analytics_uninstall_site(): void {
  global $wpdb;

  if (!class_exists('OgCensus', false)) {
    require_once __DIR__ . '/backend/framework/core/OgCensus.php';
  }
  OgCensus::uninstalled('onlygrow-analytics');

  $settings = json_decode((string) get_option('onlygrow_analytics_settings', ''), true);
  $delete   = is_array($settings) && !empty($settings['delete_on_uninstall']);

  $state_raw = get_option('onlygrow_analytics_state', null);
  $internal  = is_string($state_raw) ? (array) json_decode($state_raw, true) : [
    'ghost_key' => get_option('onlygrow_analytics_ghost_key', ''),
    'collect'   => get_option('onlygrow_analytics_collect'),
  ];

  $key   = (string) ($internal['ghost_key'] ?? '');
  $names = ['onlygrow-analytics-collect.php'];
  if (preg_match('/^[a-z0-9]{8}$/', $key)) {
    $names[] = $key . '.php';
  }
  $state = $internal['collect'] ?? null;
  if (is_array($state) && !empty($state['path']) && in_array(basename((string) $state['path']), $names, true)) {
    wp_delete_file((string) $state['path']);
  }

  if (preg_match('/^[a-z0-9]{8}$/', $key)) {
    $dir = wp_upload_dir(null, false)['basedir'] . '/' . $key;
    foreach (['a.js', 'b.js', 'c.json'] as $name) {
      if (is_file("{$dir}/{$name}")) {
        wp_delete_file("{$dir}/{$name}");
      }
    }
    if (is_dir($dir) && !glob("{$dir}/*")) {
      rmdir($dir); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty folder the plugin created in uploads.
    }
  }
  foreach ((array) ($internal['retired'] ?? []) as $retired) {
    $path = is_array($retired) ? (string) ($retired['path'] ?? '') : '';
    if (($retired['kind'] ?? '') === 'endpoint' && preg_match('/^(onlygrow-analytics-collect|[a-z0-9]{8})\.php$/', basename($path)) && is_file($path)) {
      wp_delete_file($path);
    } elseif (($retired['kind'] ?? '') === 'ghost' && preg_match('/^[a-z0-9]{8}$/', basename($path)) && is_dir($path)) {
      foreach (['a.js', 'b.js', 'c.json'] as $name) {
        if (is_file("{$path}/{$name}")) {
          wp_delete_file("{$path}/{$name}");
        }
      }
      if (!glob("{$path}/*")) {
        rmdir($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty folder the plugin created in uploads.
      }
    }
  }

  unset($internal['collect'], $internal['ghost'], $internal['retired']);
  if (is_string($state_raw)) {
    update_option('onlygrow_analytics_state', (string) wp_json_encode($internal, JSON_UNESCAPED_SLASHES), true);
  }
  delete_option('onlygrow_analytics_collect');
  delete_option('onlygrow_analytics_ghost');

  if (!$delete) {
    return;
  }

  $tables   = (array) $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'og_analytics_') . '%')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: one-time lookup of this plugin's own tables.
  $tables[] = $wpdb->prefix . 'onlygrow_analytics_views';
  foreach ($tables as $table) {
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall: the user chose to delete all of this plugin's data.
  }

  $migrations = $wpdb->prefix . 'og_migrations';
  if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($migrations))) === $migrations) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: one-time check.
    $wpdb->delete($migrations, ['plugin' => 'onlygrow-analytics'], ['%s']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: forget this plugin's migrations so a reinstall recreates its tables.
  }

  $like    = $wpdb->esc_like('onlygrow_analytics_') . '%';
  $options = (array) $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: one-time lookup of this plugin's own options.
    'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s',
    $wpdb->options,
    $like,
    $wpdb->esc_like('_transient_onlygrow_analytics_') . '%',
    $wpdb->esc_like('_transient_timeout_onlygrow_analytics_') . '%'
  ));
  foreach ($options as $option) {
    delete_option((string) $option);
  }

  delete_post_meta_by_key('_onlygrow_views');
  delete_metadata('user', 0, 'onlygrow_analytics_notices', '', true);

  $base = trailingslashit(wp_upload_dir(null, false)['basedir']) . 'onlygrow';
  require_once ABSPATH . 'wp-admin/includes/file.php';
  if (WP_Filesystem()) {
    global $wp_filesystem;
    $wp_filesystem->delete($base . '/onlygrow-analytics', true);
    if ($wp_filesystem->is_dir($base) && !$wp_filesystem->dirlist($base)) {
      $wp_filesystem->rmdir($base);
    }
  }

  onlygrow_analytics_uninstall_shared();
}

function onlygrow_analytics_uninstall_shared(): void {
  global $wpdb;

  $schemas    = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE option_name LIKE %s', $wpdb->options, '%' . $wpdb->esc_like('_og_schema'))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: one-time check for other OnlyGrow plugins.
  $migrations = $wpdb->prefix . 'og_migrations';
  $has_table  = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($migrations))) === $migrations; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: one-time check.
  $foreign    = $has_table ? (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE plugin <> %s', $migrations, 'shared')) : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: one-time check for other OnlyGrow plugins.
  $framework  = $schemas > 0 || $foreign > 0;

  if (!$framework) {
    foreach (['og_jobs', 'og_roles', 'og_schedules', 'og_migrations'] as $table) {
      $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . $table)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall: the last OnlyGrow plugin removes the shared framework tables it created.
    }
    delete_option('onlygrow_og_migrating');
  }

  if (!function_exists('get_plugins')) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
  }
  $family = array_filter(array_keys(get_plugins()), static function ($file) {
    $dir = strtok((string) $file, '/');
    return str_starts_with((string) $dir, 'onlygrow') && $dir !== 'onlygrow-analytics';
  });
  if (!$framework && !$family) {
    delete_option('onlygrow_site');
    delete_option('onlygrow_consent');
  }
}

function onlygrow_analytics_uninstall(): void {
  if (!is_multisite()) {
    onlygrow_analytics_uninstall_site();
    return;
  }
  foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site_id) {
    switch_to_blog((int) $site_id);
    onlygrow_analytics_uninstall_site();
    restore_current_blog();
  }
}

onlygrow_analytics_uninstall();

