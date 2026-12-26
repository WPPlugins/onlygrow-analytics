<?php

defined('ABSPATH') || exit;

$router->get('/og/version', function () use ($og) {
  $app = $og->appDir('version.php');
  return [
    'framework' => (string) require Og::framework('version.php'),
    'app'       => is_file($app) ? (string) require $app : null,
  ];
})->middleware('auth');
