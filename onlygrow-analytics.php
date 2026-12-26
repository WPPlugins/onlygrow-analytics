<?php
/**
 * Plugin Name:       OG Analytics
 * Plugin URI:        https://wordpress.org/plugins/onlygrow-analytics/
 * Description:       See every visit the second it happens — fast even with millions of views, and stored only in your own database.
 * Version:           0.2.25
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            OnlyGrow
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       onlygrow-analytics
 */

defined('ABSPATH') || exit;

if (version_compare(PHP_VERSION, '8.1', '<') && function_exists('add_action')) {
  add_action('admin_notices', function () {
    printf(
      '<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
      esc_html('OG Analytics'),
      /* translators: 1: required PHP version, 2: current PHP version */
      esc_html(sprintf(__('needs PHP %1$s or newer and is not running. This site uses PHP %2$s. Ask your hosting provider to update PHP.', 'onlygrow-analytics'), '8.1', PHP_VERSION))
    );
  });
  return;
}

require_once __DIR__ . '/loader.php';

OG_Loader::register([
  'slug'    => 'onlygrow-analytics',
  'file'    => __FILE__,

  'version' => require __DIR__ . '/backend/framework/version.php',

  'min'     => '0.1.145',
  'max'     => '1.0.0',
]);

if (!OG_Loader::isWordPress()) {
  OG_Loader::boot();
}

