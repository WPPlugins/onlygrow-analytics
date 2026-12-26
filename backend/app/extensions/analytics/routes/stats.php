<?php

defined('ABSPATH') || exit;

$router->get('/stats/chart', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $og->handler('analytics:segment')->set($req->string('filters', ''));
  return $og->handler('analytics:stats')->chart($req->string('period', 'today'), $req->string('series', '') === 'unique');
});

$router->get('/stats/post', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->handler('analytics:post-views')->chart($req->int('post', 0), 15);
});

$router->get('/stats/times', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $og->handler('analytics:segment')->set($req->string('filters', ''));
  return $og->handler('analytics:stats')->times($req->string('period', 'today'));
});

$router->get('/stats/summary', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $og->handler('analytics:segment')->set($req->string('filters', ''));
  if (function_exists('do_action')) {
    do_action('onlygrow_analytics_observe');
  }
  return $og->handler('analytics:stats')->summary($req->string('period', 'today'));
});

$router->get('/stats/compare', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->handler('analytics:stats')->compare();
});

$router->get('/stats/health', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->handler('analytics:health')->status();
});

$router->get('/stats/online', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->handler('analytics:stats')->online();
});

$router->get('/stats/pages', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $og->handler('analytics:segment')->set($req->string('filters', ''));
  return $og->handler('analytics:stats')->withVisitors($req->string('visitors', '') === '1')
    ->withGrowth($req->string('growth', '') === '1')->pages(
    $req->string('period', 'today'), $req->string('list', 'top'),
    (int) $req->string('limit', '10'), $req->string('q', ''), (int) $req->string('page', '0'),
    $req->string('cols', '') === '1',
    $req->string('sort', ''), $req->string('dir', 'desc')
  );
});

$router->get('/stats/sources', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $og->handler('analytics:segment')->set($req->string('filters', ''));
  return $og->handler('analytics:stats')->withVisitors($req->string('visitors', '') === '1')
    ->withGrowth($req->string('growth', '') === '1')->sources(
    $req->string('period', 'today'), $req->string('list', 'channels'),
    (int) $req->string('limit', '10'), $req->string('q', ''), (int) $req->string('page', '0'),
    $req->string('cols', '') === '1',
    $req->string('sort', ''), $req->string('dir', 'desc')
  );
});

$router->get('/stats/devices', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $og->handler('analytics:segment')->set($req->string('filters', ''));
  return $og->handler('analytics:stats')->withVisitors($req->string('visitors', '') === '1')
    ->withGrowth($req->string('growth', '') === '1')->devices(
    $req->string('period', 'today'), $req->string('list', 'browsers'),
    (int) $req->string('limit', '10'), $req->string('q', ''), (int) $req->string('page', '0'),
    $req->string('cols', '') === '1',
    $req->string('sort', ''), $req->string('dir', 'desc')
  );
});

$router->get('/stats/geo-points', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $og->handler('analytics:segment')->set($req->string('filters', ''));
  return $og->handler('analytics:stats')->points($req->string('period', 'today'));
});

$router->get('/stats/geo', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $og->handler('analytics:segment')->set($req->string('filters', ''));
  return $og->handler('analytics:stats')->withVisitors($req->string('visitors', '') === '1')
    ->withGrowth($req->string('growth', '') === '1')->geo(
    $req->string('period', 'today'), $req->string('list', 'countries'),
    (int) $req->string('limit', '10'), $req->string('q', ''), (int) $req->string('page', '0'),
    $req->string('cols', '') === '1',
    $req->string('sort', ''), $req->string('dir', 'desc')
  );
});

$router->get('/stats/filter-options', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->handler('analytics:segment')->options();
});

$router->get('/stats/filter-values', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  return $og->handler('analytics:segment')->values(
    $req->string('list', 'pages'), $req->string('q', ''), (int) $req->string('limit', '50'), $req->string('ids', '')
  );
});

$router->get('/stats/content', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $og->handler('analytics:segment')->set($req->string('filters', ''));
  return $og->handler('analytics:content')->run($req->string('period', 'today'), $req->string('list', 'category'),
    (int) $req->string('limit', '15'), (int) $req->string('page', '0'), $req->string('sort', ''), $req->string('dir', 'desc'),
    $req->string('growth', '') === '1');
});

$router->get('/stats/visitor', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $res = $og->handler('analytics:visitor-profile')->run((int) $req->string('session', '0'));
  return $res ?? OgResponse::json(['error' => 'not_found'], 404);
});

$router->get('/stats/visitors', function ($req) use ($og) {
  if (!(function_exists('onlygrow_analytics_can_read') ? onlygrow_analytics_can_read() : Og::isDev())) {
    return OgResponse::json(['error' => 'forbidden'], 403);
  }
  $og->handler('analytics:segment')->set($req->string('filters', ''));
  $h      = $og->handler('analytics:visitors');
  $period = $req->string('period', 'today');
  return match ($req->string('list', 'recent')) {
    'languages' => $h->languages($period, (int) $req->string('limit', '10')),
    'frequency' => $h->frequency($period),
    'top'       => $h->top($period, (int) $req->string('limit', '10'), (int) $req->string('page', '0')),
    'online'    => $h->online((int) $req->string('limit', (string) $h::ONLINE_MAX)),
    default     => $h->recent($period, (int) $req->string('per_page', $req->string('limit', '10')), (int) $req->string('page', '0'),
      $req->string('sort', ''), $req->string('dir', 'desc'), $req->string('columns', ''), $req->string('export', '') === '1'),
  };
});

