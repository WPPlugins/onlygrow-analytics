<?php

defined('ABSPATH') || exit;

add_action('admin_menu', static function () use ($instance) {
  if (!onlygrow_analytics_can_read()) {
    return;
  }
  add_menu_page(
    __('OG Analytics', 'onlygrow-analytics'),
    __('OG Analytics', 'onlygrow-analytics'),
    'read',
    $instance->slug(),
    static function () use ($instance) {
      echo '<div id="og-' . esc_attr($instance->short()) . '-app" class="og-analytics-app"></div>';
    },
    onlygrow_analytics_menu_icon(),
    3
  );
});

add_filter('admin_body_class', static function (string $classes) use ($instance): string {
  $screen = function_exists('get_current_screen') ? get_current_screen() : null;
  if ($screen && $screen->id === 'toplevel_page_' . $instance->slug()) {
    $classes .= ' onlygrow-on og-' . $instance->short() . '-on';
  }
  return $classes;
});

add_action('admin_enqueue_scripts', static function (string $hook) use ($instance, $og) {
  if ($hook !== 'toplevel_page_' . $instance->slug()) {
    return;
  }
  $version = get_file_data($og['file'], ['version' => 'Version'], 'plugin')['version'];

  wp_register_style('og-analytics-admin', false, [], $version);
  wp_enqueue_style('og-analytics-admin');
  $app = '#og-' . $instance->short() . '-app';
  wp_add_inline_style('og-analytics-admin', '
    body.onlygrow-on #wpbody-content {
      display: flex; flex-direction: column; padding-bottom: 0;
      height: calc(100dvh - var(--wp-admin--admin-bar--height, 32px));
    }
    body.onlygrow-on #wpbody-content > .clear { display: none; }
    body.onlygrow-on #wpfooter { display: none; }
    body.onlygrow-on ' . $app . ' { flex: 1 1 0; min-height: 0; --og-shell-h: 100%; margin-left: -20px; }
    @media screen and (max-width: 782px) { body.onlygrow-on ' . $app . ' { margin-left: -10px; } }
    body.onlygrow-on .og-instance { --og-z-modal: 160000; --og-z-toast: 170000; --og-z-tooltip: 170010; }
    body.onlygrow-on:has(' . $app . '[data-mode="dark"]) #adminmenu a.wp-has-current-submenu:after,
    body.onlygrow-on:has(' . $app . '[data-mode="dark"]) #adminmenu > li.current > a.current:after { border-right-color: #131313; }
  ');

  $fw = Og::frameworkVersion();
  wp_enqueue_style('og-analytics-base', plugins_url('public/framework/css/base.css', $og['file']), [], $fw);
  wp_enqueue_style('og-analytics-grid', plugins_url('public/framework/css/grid.css', $og['file']), ['og-analytics-base'], $fw);
  wp_enqueue_style('og-analytics-app', plugins_url('public/app/extensions/analytics/assets/css/main.css', $og['file']), [], $version);

  wp_register_script('og-analytics-core', plugins_url('public/framework/og.js', $og['file']), [], Og::frameworkVersion(), ['in_footer' => true]);
  $config = [
    'slug'    => $instance->slug(),
    'mount'   => '#og-' . $instance->short() . '-app',
    'title'   => 'OG Analytics',
    'lang'    => str_starts_with(get_user_locale(), 'es') ? 'es' : 'en',
    ...OgWp::frontend($instance, plugins_url('public/app/', $og['file']), $version),
    'layout'  => ['type' => 'iconbar', 'position' => 'auto', 'barAt' => 535, 'stackAt' => 750],
    'theme'   => ['name' => 'cobalt', 'mode' => 'light', 'toggle' => false],
    'nav'     => ['default' => 'analytics/dashboard'],
    'route'   => ['enabled' => true, 'mode' => 'hash'],
    'api'     => rest_url($instance->restNamespace()),
    'wpNonce' => wp_create_nonce('wp_rest'),
    'ajaxUrl' => admin_url('admin-ajax.php'),
    'ui'      => $instance->helper('analytics:settings')->ui(),
    'wpWeekStart' => (int) get_option('start_of_week', 1),
    'journey' => $instance->helper('analytics:journey')->toArray(),
    'taxonomies' => $instance->handler('analytics:content')->lists(),
    'notices' => $instance->handler('analytics:notices')->forPage(),
    'boot'    => ['extensions/analytics/assets/js/lib/api.js', 'extensions/analytics/assets/js/notices.js'],
    'abilities' => onlygrow_analytics_can_manage() ? ['analytics.manage'] : [],
    'components' => [
      'toast' => ['position' => 'top-center', 'offset' => ['top' => 'var(--wp-admin--admin-bar--height, 0px)']],
    ],
  ];
  $filtered = apply_filters('onlygrow_analytics_page_config', $config, $instance);
  $config = is_array($filtered) ? $filtered : $config;
  wp_add_inline_script('og-analytics-core', '(window.OGBoot = window.OGBoot || []).push(' . wp_json_encode($config) . ');', 'before');
  wp_enqueue_script('og-analytics-core');
});

