<?php

defined('ABSPATH') || exit;

$router->post('/_og/notices', function ($req) use ($og) {
  if (!$og->auth->check()) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $notices = $og->notices;
  $id      = $req->string('id');
  $action  = $req->string('action');
  if (!preg_match($notices::ID, $id) || !$notices->mark($id, $action)) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return ['ok' => true];
});
