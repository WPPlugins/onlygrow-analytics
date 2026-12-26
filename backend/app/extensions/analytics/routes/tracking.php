<?php

defined('ABSPATH') || exit;

if (Og::isWordPress()) {
  return;
}

$router->post('/track', function ($req) use ($og) {
  $data = $req->input();
  if (!is_array($data) || !$data) {
    $data = json_decode($req->raw(), true);
  }
  $status = $og->handler('analytics:track')->receive($data, $_SERVER);
  return $status === 204 ? OgResponse::noContent() : OgResponse::json(['error' => 'not_tracked'], $status);
});

$router->get('/process/check', function () use ($og) {
  $check = $og->handler('analytics:processor')->check();
  return $check['should_process'] ? $check : OgResponse::noContent();
});

$router->post('/process', function ($req) use ($og) {
  $force = Og::isDev() && $req->bool('force');
  return $og->handler('analytics:processor')->run($force);
});

