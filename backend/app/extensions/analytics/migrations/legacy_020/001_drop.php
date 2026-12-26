<?php

defined('ABSPATH') || exit;

global $wpdb;
if (!isset($wpdb->prefix)) {
  return [];
}
return [
  "DROP TABLE IF EXISTS {$wpdb->prefix}onlygrow_analytics_views",
  "DELETE FROM {$wpdb->options} WHERE option_name = 'onlygrow_analytics_schema'",
];
