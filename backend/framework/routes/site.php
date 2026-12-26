<?php

defined('ABSPATH') || exit;

$onlygrow_site_guard = static function (): ?OgResponse {
  if (!Og::isWordPress()) {
    return OgResponse::json(['error' => 'not_found'], 404);
  }
  return current_user_can('manage_options') ? null : OgResponse::json(['error' => 'forbidden'], 403);
};

$router->get('/_og/site', function ($req) use ($onlygrow_site_guard) {
  return $onlygrow_site_guard() ?? ['site' => OgWp::site()];
});

$router->post('/_og/site', function ($req) use ($og, $onlygrow_site_guard) {
  if ($deny = $onlygrow_site_guard()) {
    return $deny;
  }
  $site = OgWp::saveSite(sanitize_key($req->string('type')), $og->slug());
  return $site ? ['site' => $site] : OgResponse::json(['error' => 'invalid_type', 'types' => array_keys(OgWp::SITE_TYPES)], 422);
});

$router->get('/_og/consent', function ($req) use ($onlygrow_site_guard) {
  return $onlygrow_site_guard() ?? ['consent' => OgWp::consent()];
});

$router->post('/_og/consent', function ($req) use ($og, $onlygrow_site_guard) {
  if ($deny = $onlygrow_site_guard()) {
    return $deny;
  }
  $c = OgWp::saveConsent(sanitize_key($req->string('state')), $og->slug(), sanitize_key($req->string('where')));
  return $c ? ['consent' => $c] : OgResponse::json(['error' => 'invalid_state', 'states' => ['yes', 'no']], 422);
});

$router->get('/_og/family', function ($req) use ($og, $onlygrow_site_guard) {
  if ($deny = $onlygrow_site_guard()) {
    return $deny;
  }
  if (!OgWp::consented()) {
    return OgResponse::json(['error' => 'no_consent'], 403);
  }
  $sig = (string) get_option($og->slug() . '_og_schema', '');
  try {
    $list = $og->cache->remember('og:family:' . md5($sig), function () use ($og) {
      $res = $og->http->to('https://api.onlygrow.co/v1/family')->withHeaders(['User-Agent' => 'OnlyGrow/1.0'])->timeout(10)->get();
      if (!$res['success'] || !is_array($res['data']['plugins'] ?? null)) {
        throw new RuntimeException('family: ' . ($res['error'] ?? 'HTTP ' . $res['status']));   // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught below, never printed.
      }
      return $res['data']['plugins'];
    }, 43200);
  } catch (Throwable $e) {
    return OgResponse::json(['error' => 'unavailable'], 503);
  }
  if (!function_exists('get_plugins')) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
  }
  $files = [];
  foreach (array_keys(get_plugins()) as $file) {
    $files[dirname($file)] = $file;
  }
  $out = [];
  foreach ($list as $p) {
    if (!is_array($p) || empty($p['slug']) || !is_string($p['slug'])) {
      continue;
    }
    $file     = $files[$p['slug']] ?? null;
    $p['installed'] = $file !== null;
    $p['active']    = $file !== null && is_plugin_active($file);
    $out[] = $p;
  }
  return ['plugins' => $out, 'current' => $og->slug()];
});
