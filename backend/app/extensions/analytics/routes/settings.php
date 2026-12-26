<?php

defined('ABSPATH') || exit;

$router->get('/settings/ui', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->helper('analytics:settings')->ui();
});

$router->post('/settings/ui', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $settings = $og->helper('analytics:settings');
  $schema = $settings->uiSchema();
  $input = [];
  foreach (array_keys($schema['choices']) as $key) {
    $input[$key] = $req->string($key);
  }
  foreach ($schema['flags'] as $key) {
    $input[$key] = $req->bool($key);
  }
  $input['counter_text'] = $req->string('counter_text');
  $input['counter_min']  = $req->string('counter_min');
  return $settings->saveUi($input);
});

$router->get('/settings/post-types', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->helper('analytics:settings')->postTypes();
});

$router->get('/settings/admin', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->helper('analytics:settings')->admin();
});

$router->post('/settings/admin', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $columns = $req->input('views_column');
  $vroles  = $req->input('view_roles');
  $all     = $req->input();
  return $og->helper('analytics:settings')->saveAdmin([
    'views_column'       => is_array($columns) ? $columns : [],
    'view_roles'         => is_array($vroles) ? $vroles : [],
    'views_column_label' => $req->string('views_column_label'),
    'views_column_text'  => $req->string('views_column_text'),
    'editor_panel'       => $req->bool('editor_panel'),
    'dashboard_widget'   => $req->bool('dashboard_widget'),
    'admin_bar_views'    => $req->bool('admin_bar_views'),
  ] + (is_array($all) ? $all : []));
});

$router->get('/settings/content-types', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->helper('analytics:settings')->contentTypes();
});

$router->get('/settings/export', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return ['plugin' => 'onlygrow-analytics', 'type' => 'settings', 'format' => 1, 'exported_at' => gmdate('Y-m-d H:i:s'),
    'settings' => $og->helper('analytics:settings')->exportAll()];
});

$router->post('/settings/import', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $file = $req->input('file');
  if (!is_array($file) || ($file['plugin'] ?? '') !== 'onlygrow-analytics' || ($file['type'] ?? '') !== 'settings'
      || !is_array($file['settings'] ?? null)) {
    return OgResponse::json(['error' => 'invalid_file'], 422);
  }
  return ['imported' => $og->helper('analytics:settings')->importAll($file['settings'], $og->dir($og->slug() . '.php'))];
});

$router->get('/tools/export', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $og->handler('analytics:segment')->set($req->string('filters', ''));
  return $og->handler('analytics:export')->run($req->string('set', 'daily'), $req->string('from', ''), $req->string('to', ''));
});

$router->get('/settings/roles', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->helper('analytics:settings')->roles();
});

$router->get('/settings/tracking', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $settings = $og->helper('analytics:settings');
  return $settings->tracking() + ['my_ip' => $settings->visitorIp(['REMOTE_ADDR' => $req->ip()])];
});

$router->post('/settings/tracking', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $types = $req->input('exclude_post_types');
  $ips   = $req->input('exclude_ips');
  $all   = $req->input();
  return $og->helper('analytics:settings')->saveTracking([
    'exclude_post_types' => is_array($types) ? $types : [],
    'exclude_ips_input' => $req->string('exclude_ips_input'),
    'exclude_ips'       => is_array($ips) ? $ips : [],
    'exclude_ips_list'  => $req->string('exclude_ips_list'),
    'exclude_rules'     => $req->string('exclude_rules'),
    'block_referrer_spam' => $req->bool('block_referrer_spam'),
    'exclude_flagged'     => $req->bool('exclude_flagged'),
    'bot_view_threshold'  => $req->int('bot_view_threshold'),
    'count_logged_in'     => $req->bool('count_logged_in'),
    'exclude_roles'       => is_array($req->input('exclude_roles')) ? $req->input('exclude_roles') : [],
    'ignore_browser'      => $req->bool('ignore_browser'),
  ] + (is_array($all) ? $all : []));
});

$router->get('/settings/data', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $settings = $og->helper('analytics:settings');
  return $settings->data() + ['my_ip' => $settings->visitorIp(['REMOTE_ADDR' => $req->ip()])];
});

$router->post('/settings/data', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->helper('analytics:settings')->saveData([
    'raw_retention_days'  => $req->int('raw_retention_days'),
    'delete_on_uninstall' => $req->bool('delete_on_uninstall'),
    'uninstall_confirm'   => $req->string('uninstall_confirm'),
    'anonymize_ip'        => $req->bool('anonymize_ip'),
  ]);
});

$router->post('/settings/reset', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $settings = $og->helper('analytics:settings');
  if (strtolower(trim($req->string('reset_confirm'))) !== $settings::RESET_PHRASE) {
    return OgResponse::json(['error' => 'confirm'], 422);
  }
  $done = $og->handler('analytics:reset')->run();
  return $done['status'] === 'busy' ? OgResponse::json(['error' => 'busy'], 409) : $done;
});

$router->post('/tools/restore-defaults', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $settings = $og->helper('analytics:settings');
  if (strtolower(trim($req->string('defaults_confirm'))) !== $settings::DEFAULTS_PHRASE) {
    return OgResponse::json(['error' => 'confirm'], 422);
  }
  $settings->restoreDefaults();
  return ['status' => 'ok'];
});

$router->get('/settings/track', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->helper('analytics:settings')->track();
});

$router->post('/settings/track', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->helper('analytics:settings')->saveTrack(['ghost_mode' => $req->bool('ghost_mode'), 'visitor_mode' => (string) $req->input('visitor_mode', ''),
    'tracking_paused' => $req->bool('tracking_paused')], $og->dir($og->slug() . '.php'));
});

$router->post('/settings/erase-ips', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $erase = $og->load('handler', 'analytics:erase-ip');
  $raw = preg_split('/[\s,]+/', (string) $req->input('ips', ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
  [$ips, $dropped] = $og->helper('analytics:settings')->ipRules(array_slice($raw, 0, $erase::MAX_RULES));
  $result = $og->handler('analytics:erase-ip')->run(array_values(array_unique($ips)), $req->bool('erase'));
  if ($result['status'] === 'busy') {
    return OgResponse::json(['error' => 'busy'], 409);
  }
  return $result + ['dropped' => $dropped];
});

$router->get('/settings/spam-list', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $spam = $og->handler('analytics:spam-list');
  return $spam->info() + ['domains' => $spam->domains()];
});

$router->get('/settings/info', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->handler('analytics:info')->run();
});

$router->get('/settings/geo', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->handler('analytics:geo')->status();
});

$router->post('/settings/geo/download', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->handler('analytics:geo')->request();
});

$router->get('/tools/history', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->handler('analytics:history')->list();
});

$router->post('/tools/history/run', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $history = $og->handler('analytics:history');
  $source  = $req->string('source');
  if (!$history::isSource($source)) {
    return OgResponse::json(['error' => 'unknown_source'], 422);
  }
  $cursor = $req->string('cursor');
  return $history->run($source, $cursor !== '' ? $cursor : null);
});

$router->post('/tools/history/undo', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $history = $og->handler('analytics:history');
  $source  = $req->string('source');
  if (!$history::isSource($source)) {
    return OgResponse::json(['error' => 'unknown_source'], 422);
  }
  return $history->undo($source);
});

$router->get('/tools/diagnose', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_manage') ? onlygrow_analytics_can_manage() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->handler('analytics:diagnose')->run();
});
