<?php

defined('ABSPATH') || exit;

$onlygrow_analytics_rest_fallback = static function () use ($instance) {
  check_ajax_referer('wp_rest');
  $raw   = isset($_REQUEST['route']) ? sanitize_text_field(wp_unslash($_REQUEST['route'])) : '';   // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked by check_ajax_referer() above.
  $parts = explode('?', $raw, 2);
  $route = trim($parts[0], '/');
  if ($route === '' || !preg_match('#^[a-z0-9/_-]+$#i', $route)) {
    wp_send_json(['error' => 'not_found'], 404);
  }
  $query = [];
  if (isset($parts[1])) {
    parse_str($parts[1], $query);
  }
  $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD']))) : 'GET';
  $req    = new WP_REST_Request($method === 'POST' ? 'POST' : 'GET', '/' . $instance->restNamespace() . '/' . $route);
  $req->set_query_params(array_map('sanitize_text_field', array_map('strval', array_filter($query, 'is_scalar'))));
  if ($method === 'POST') {
    $req->set_header('Content-Type', 'application/json');
    $req->set_body((string) file_get_contents('php://input'));
  }
  if (isset($_SERVER['HTTP_X_USER_TIMEZONE'])) {
    $req->set_header('X-User-Timezone', sanitize_text_field(wp_unslash($_SERVER['HTTP_X_USER_TIMEZONE'])));
  }
  if (isset($_SERVER['HTTP_X_LANG'])) {
    $req->set_header('X-Lang', sanitize_text_field(wp_unslash($_SERVER['HTTP_X_LANG'])));
  }
  $res = rest_do_request($req);
  wp_send_json($res->get_data(), $res->get_status());
};
add_action('wp_ajax_onlygrow_analytics_rest', $onlygrow_analytics_rest_fallback);

