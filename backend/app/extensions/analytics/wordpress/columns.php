<?php

defined('ABSPATH') || exit;

$onlygrow_analytics_views_header = static function () use ($instance): string {
  $label = esc_html($instance->helper('analytics:settings')->viewsColumnText());
  return '<span class="oga-col-head" data-og-tooltip="OG Analytics">'
    . ($instance->helper('analytics:settings')->get('views_column_label') === 'icon'
      ? '<span class="oga-col-icon">' . wp_kses(onlygrow_analytics_icon('eye'), onlygrow_analytics_icon_kses())
        . '<span class="screen-reader-text">' . $label . '</span></span>'
      : $label)
    . '</span>';
};

$onlygrow_analytics_views_css = static function (string $column) use ($og): void {
  add_action('admin_enqueue_scripts', static function () use ($column, $og): void {
    wp_register_style('og-analytics-columns', false, [], null);   // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- inline-only handle, nothing is downloaded.
    wp_enqueue_style('og-analytics-columns');
    wp_add_inline_style('og-analytics-columns', ".fixed .column-{$column} { width: 6em; text-align: left; }"
      . " .column-{$column} .oga-col-icon { display: inline-flex; vertical-align: middle; color: #3c434a; }"
      . " .column-{$column} .oga-col-icon svg { display: block; }"
      . " .column-{$column} .oga-col-num { display: block; }");

    wp_register_script('og-analytics-columns', false, [], null, ['in_footer' => true]);   // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- inline-only handle, nothing is downloaded.
    wp_enqueue_script('og-analytics-columns');
    wp_add_inline_script('og-analytics-columns', '(function (src) {'
      . ' var types = ["pointerover", "focusin"];'
      . ' function first(e) {'
      . '  var h = e.target && e.target.closest && e.target.closest(".column-' . $column . ' [data-og-tooltip]");'
      . '  if (!h) return;'
      . '  types.forEach(function (t) { document.removeEventListener(t, first, true); });'
      . '  if (window.OG) return;'
      . '  var s = document.createElement("script"); s.src = src; document.head.appendChild(s);'
      . '  var n = 0, wait = setInterval(function () {'
      . '   if (window.OG && OG._ready) { clearInterval(wait); if (h.matches(":hover") || h.contains(document.activeElement)) h.dispatchEvent(new Event(e.type, { bubbles: true })); }'
      . '   else if (++n > 100) clearInterval(wait);'
      . '  }, 50);'
      . ' }'
      . ' types.forEach(function (t) { document.addEventListener(t, first, true); });'
      . '})(' . wp_json_encode(plugins_url('public/framework/og.js', $og['file']) . '?ver=' . Og::frameworkVersion()) . ');');
  });
};

$onlygrow_analytics_cell_kses = [
  'svg'  => ['class' => true, 'style' => true, 'width' => true, 'height' => true, 'viewbox' => true, 'aria-hidden' => true],
  'g'    => ['data-og-tooltip' => true, 'data-og-tooltip-opts' => true],
  'rect' => ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'fill' => true],
];

add_action('load-edit.php', static function () use ($instance, $onlygrow_analytics_views_header, $onlygrow_analytics_views_css, $onlygrow_analytics_cell_kses) {
  $type = function_exists('get_current_screen') && get_current_screen() ? get_current_screen()->post_type : '';
  $on   = (array) $instance->helper('analytics:settings')->get('views_column_types');
  if ($type === '' || !in_array($type, $on, true) || !onlygrow_analytics_can_read()) {
    return;
  }
  $meta   = $instance->load('handler', 'analytics:post-views')::META;
  $column = 'onlygrow_analytics_views';
  $header = $onlygrow_analytics_views_header();

  add_filter("manage_{$type}_posts_columns", static function (array $columns) use ($column, $header): array {
    $columns[$column] = $header;
    return $columns;
  });

  $pending = null;
  add_action("manage_{$type}_posts_custom_column", static function (string $name, int $postId) use ($column, $meta, $instance, &$pending, $onlygrow_analytics_cell_kses): void {
    if ($name === $column) {
      $pending ??= $instance->handler('analytics:pending')->viewsByPost();
      $above   = apply_filters('onlygrow_analytics_views_cell', '', $postId, $instance);
      if (is_string($above) && $above !== '') {
        echo wp_kses($above, $onlygrow_analytics_cell_kses);
      }
      echo '<span class="oga-col-num">' . esc_html(number_format_i18n((int) get_post_meta($postId, $meta, true) + ($pending[$postId] ?? 0))) . '</span>';
    }
  }, 10, 2);

  add_filter("manage_edit-{$type}_sortable_columns", static function (array $columns) use ($column): array {
    $columns[$column] = [$column, true];
    return $columns;
  });

  add_action('pre_get_posts', static function (WP_Query $query) use ($column, $meta): void {
    if (!$query->is_main_query() || $query->get('orderby') !== $column) {
      return;
    }
    $query->set('meta_query', [
      'relation' => 'OR',
      ['key' => $meta, 'compare' => 'NOT EXISTS'],
      'og_views' => ['key' => $meta, 'type' => 'NUMERIC'],
    ]);
    $query->set('orderby', 'og_views');
  });

  $onlygrow_analytics_views_css($column);
});

do_action('onlygrow_analytics_admin_columns', $instance, $onlygrow_analytics_views_header, $onlygrow_analytics_views_css);

