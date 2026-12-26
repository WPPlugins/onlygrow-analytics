<?php

defined('ABSPATH') || exit;

add_action('admin_bar_menu', static function (WP_Admin_Bar $bar) use ($instance) {
  if (!onlygrow_analytics_can_read() || !$instance->helper('analytics:settings')->get('admin_bar_views')) {
    return;
  }
  $post = null;
  if (is_admin()) {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && $screen->base === 'post') {
      $post = get_post();
    }
  } elseif (is_singular()) {
    $post = get_queried_object();
  }
  if (!$post instanceof WP_Post || !in_array($post->post_type, (array) $instance->helper('analytics:settings')->get('views_column_types'), true)) {
    return;
  }

  $views = (int) get_post_meta($post->ID, $instance->load('handler', 'analytics:post-views')::META, true)
    + ($instance->handler('analytics:pending')->viewsByPost()[$post->ID] ?? 0);
  $bar->add_node([
    'id'    => 'onlygrow-analytics-views',
    'title' => '<span class="ab-icon oga-ab-eye" aria-hidden="true"></span>'
      . '<span class="oga-ab-views">' . esc_html(number_format_i18n($views)) . '</span>',
    'href'  => admin_url('admin.php?page=' . $instance->slug()),
    'meta'  => [
      /* translators: %s: number of page views. */
      'title' => sprintf(_n('%s view (all time)', '%s views (all time)', $views, 'onlygrow-analytics'), number_format_i18n($views)),
    ],
  ]);
}, 90);

$onlygrow_analytics_admin_bar_css = static function () {
  if (!is_admin_bar_showing()) {
    return;
  }
  $svg  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#000" stroke-width="2"'
    . ' stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/>'
    . '<circle cx="12" cy="12" r="3.5"/><circle cx="12" cy="12" r="1.3" fill="#000" stroke="none"/></svg>';
  $mask = 'url("data:image/svg+xml,' . rawurlencode($svg) . '") center / contain no-repeat';
  $id   = '#wpadminbar #wp-admin-bar-onlygrow-analytics-views';
  wp_add_inline_style('admin-bar', "{$id} .oga-ab-eye { width: 17px; height: 32px; margin-right: 6px; }"
    . " {$id} .oga-ab-eye:before { content: ''; display: block; width: 17px; height: 17px; top: 4px;"
    . " background-color: currentColor; transition: none; -webkit-mask: {$mask}; mask: {$mask}; }");
};
add_action('wp_enqueue_scripts', $onlygrow_analytics_admin_bar_css);
add_action('admin_enqueue_scripts', $onlygrow_analytics_admin_bar_css);

