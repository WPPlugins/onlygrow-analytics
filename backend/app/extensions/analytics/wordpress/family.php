<?php

defined('ABSPATH') || exit;

add_filter('onlygrow_analytics_journey', static function ($journey, $token = '', $until = '', $days = 90) use ($instance) {
  if (is_array($journey)) {
    return $journey;
  }
  return $instance->handler('analytics:touches')->sessions((string) $token, (string) $until, (int) $days);
}, 10, 4);

add_filter('onlygrow_census_installed_at', static function ($at, $slug = '') use ($instance) {
  return $slug === 'onlygrow-analytics' ? $instance->helper('analytics:journey')->installedAt() : $at;
}, 10, 2);
