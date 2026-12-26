<?php

defined('ABSPATH') || exit;

$onlygrow_analytics_comment_spam = static function () use ($instance): void {
  if ($instance->helper('analytics:settings')->get('exclude_comment_spam')) {
    $instance->handler('analytics:comment-spam')->run();
  }
};
add_action('spammed_comment', $onlygrow_analytics_comment_spam);
add_action('unspammed_comment', $onlygrow_analytics_comment_spam);
add_action('update_option_disallowed_keys', $onlygrow_analytics_comment_spam);

