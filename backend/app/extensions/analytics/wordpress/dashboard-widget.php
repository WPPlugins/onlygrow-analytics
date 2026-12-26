<?php

defined('ABSPATH') || exit;

add_action('wp_dashboard_setup', static function () use ($instance) {
  if (!onlygrow_analytics_can_read() || !$instance->helper('analytics:settings')->get('dashboard_widget')) {
    return;
  }
  $title = '<span>' . esc_html__('OG Analytics', 'onlygrow-analytics') . '</span>'
    . '<a class="button button-small oga-wpw-open" href="' . esc_url(admin_url('admin.php?page=' . $instance->slug() . '#/dashboard')) . '">'
    . '<span class="oga-wpw-pulse" aria-hidden="true"></span>' . esc_html__('View online visits', 'onlygrow-analytics') . '</a>';
  wp_add_dashboard_widget(
    'onlygrow_analytics_dashboard',
    $title,
    static function () {
      ?>
      <div class="og-analytics-app oga-wpw" data-oga-wpw>
        <div class="oga-wpw-head">
          <div class="oga-legend" data-oga-legend></div>
          <div class="oga-wpw-periods" role="group">
            <button type="button" class="button button-small button-primary" data-period="today" aria-pressed="true"><?php esc_html_e('Today', 'onlygrow-analytics'); ?></button>
            <button type="button" class="button button-small" data-period="d7" aria-pressed="false"><?php esc_html_e('7 days', 'onlygrow-analytics'); ?></button>
          </div>
        </div>
        <div class="oga-wpw-chart" data-oga-chart></div>
        <div class="oga-wpw-totals" data-oga-totals></div>
        <div class="oga-wpw-compare" data-oga-compare hidden></div>
        <p class="oga-wpw-status" data-oga-status hidden></p>
      </div>
      <?php
    }
  );
});

add_action('admin_enqueue_scripts', static function (string $hook) use ($instance, $og) {
  if ($hook !== 'index.php' || !onlygrow_analytics_can_read() || !$instance->helper('analytics:settings')->get('dashboard_widget')) {
    return;
  }
  $version = get_file_data($og['file'], ['version' => 'Version'], 'plugin')['version'];
  $assets  = 'public/app/extensions/analytics/assets/';
  $url     = static fn (string $path) => plugins_url($assets . $path, $og['file']);

  wp_enqueue_style('og-analytics-bars3d', $url('css/charts/bars3d.css'), [], $version);
  wp_enqueue_style('og-analytics-wp-widget', $url('css/wp-widget/dashboard-widget.css'), ['og-analytics-bars3d'], $version);

  wp_enqueue_script('og-analytics-bars3d', $url('js/charts/bars3d.js'), [], $version, ['in_footer' => true]);
  wp_enqueue_script('og-analytics-visits-chart', $url('js/dashboard/visits-chart.js'), ['og-analytics-bars3d'], $version, ['in_footer' => true]);
  wp_enqueue_script('og-analytics-wp-widget', $url('js/wp-widget/dashboard-widget.js'), ['og-analytics-visits-chart'], $version, ['in_footer' => true]);
  $series = array_values(array_intersect(['views', 'visits', 'first'],
    (array) apply_filters('onlygrow_analytics_widget_series', ['visits'])));
  wp_add_inline_script('og-analytics-wp-widget', 'window.ogAnalyticsWidget = ' . wp_json_encode([
    'api'     => trailingslashit(rest_url($instance->restNamespace())),
    'series'  => $series ?: ['visits'],
    'nonce'   => wp_create_nonce('wp_rest'),
    'locale'  => str_starts_with(get_user_locale(), 'es') ? 'es' : 'en',
    't'       => [
      'views'  => __('Page views', 'onlygrow-analytics'),
      'visits' => __('Visits', 'onlygrow-analytics'),
      'first'  => __('First-time visitors', 'onlygrow-analytics'),
      'today'  => __('Today', 'onlygrow-analytics'),
      /* translators: %s: share of visits that were first-time visitors, e.g. "70 %". */
      'first_pct' => __('%s of visits', 'onlygrow-analytics'),
      'error'  => __('The chart could not be loaded. Try again in a moment.', 'onlygrow-analytics'),
      'compare'     => __('Compared with the previous period', 'onlygrow-analytics'),
      'compare_tip' => __('Each row against the same number of days just before it; today and the rows that end today, up to this same time.', 'onlygrow-analytics'),
      'period'      => __('Period', 'onlygrow-analytics'),
      'p_today'     => __('Today', 'onlygrow-analytics'),
      'p_yesterday' => __('Yesterday', 'onlygrow-analytics'),
      'p_d7'        => __('Last 7 days', 'onlygrow-analytics'),
      'p_d30'       => __('Last 30 days', 'onlygrow-analytics'),
      'p_d365'      => __('Last 12 months', 'onlygrow-analytics'),
      /* translators: %s: the value of the previous period, e.g. "1,240". */
      'prev'        => __('Previous period: %s', 'onlygrow-analytics'),
    ],
  ]) . ';', 'before');
});

