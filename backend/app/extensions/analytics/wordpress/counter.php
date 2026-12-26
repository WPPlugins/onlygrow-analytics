<?php

defined('ABSPATH') || exit;

add_shortcode('onlygrow_analytics_views', static function ($atts) use ($instance): string {
  $atts = shortcode_atts(['id' => 0], (array) $atts, 'onlygrow_analytics_views');
  $id   = absint($atts['id']) ?: (int) get_the_ID();
  if ($id < 1) {
    return '';
  }
  $settings = $instance->helper('analytics:settings');
  $n        = (int) get_post_meta($id, $instance->load('handler', 'analytics:post-views')::META, true);
  if ($n < (int) $settings->get('counter_min')) {
    return '';
  }
  $number   = '<span class="onlygrow-analytics-views__count">' . esc_html(number_format_i18n($n)) . '</span>';
  if ($settings->get('counter_label', 'icon') === 'text') {
    $word = trim((string) $settings->get('counter_text')) ?: _n('view', 'views', $n, 'onlygrow-analytics');
    return '<span class="onlygrow-analytics-views onlygrow-analytics-views--text">' . $number
      . ' <span class="onlygrow-analytics-views__label">' . esc_html($word) . '</span></span>';
  }
  /* translators: %s: number of views of this post */
  $text = sprintf(_n('%s view', '%s views', $n, 'onlygrow-analytics'), number_format_i18n($n));
  return '<span class="onlygrow-analytics-views onlygrow-analytics-views--icon" title="' . esc_attr($text) . '">'
    . '<span class="onlygrow-analytics-views__icon">' . wp_kses(onlygrow_analytics_icon('eye'), onlygrow_analytics_icon_kses()) . '</span>'
    . $number . '<span class="screen-reader-text">' . esc_html($text) . '</span></span>';
});

add_action('wp_enqueue_scripts', static function () use ($instance) {
  if (!is_singular() || $instance->helper('analytics:settings')->get('counter_position', 'none') === 'none') {
    return;
  }
  wp_register_style('onlygrow-analytics-views', false, [], null);   // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- inline-only handle, nothing is downloaded.
  wp_enqueue_style('onlygrow-analytics-views');
  wp_add_inline_style('onlygrow-analytics-views', '.onlygrow-analytics-views{display:inline-flex;align-items:center;gap:.35em;font-size:.9em;opacity:.75}'
    . '.onlygrow-analytics-views__icon{display:inline-flex}.onlygrow-analytics-views__icon svg{width:.8rem;height:.8rem;opacity:.75}');
});

add_filter('the_content', static function ($content) use ($instance) {
  $settings = $instance->helper('analytics:settings');
  $where    = $settings->get('counter_position', 'none');
  if (!in_array($where, ['before', 'after'], true) || !is_singular() || !in_the_loop() || !is_main_query()) {
    return $content;
  }
  if (!in_array(get_post_type(), (array) $settings->get('views_column_types'), true)) {
    return $content;
  }
  $html = do_shortcode('[onlygrow_analytics_views]');
  if ($html === '') {
    return $content;
  }
  $counter = '<p class="onlygrow-analytics-views-wrap">' . $html . '</p>';
  return $where === 'before' ? $counter . $content : $content . $counter;
}, 20);

