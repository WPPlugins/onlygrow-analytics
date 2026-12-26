<?php

defined('ABSPATH') || exit;

foreach (['functions', 'icons', 'tracker', 'processing', 'admin-page', 'columns', 'editor-panel', 'admin-bar', 'dashboard-widget', 'rest-fallback', 'counter', 'comment-spam', 'changelog', 'optimizers', 'welcome', 'family'] as $onlygrow_analytics_part) {
  require __DIR__ . '/wordpress/' . $onlygrow_analytics_part . '.php';
}

