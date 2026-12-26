<?php

defined('ABSPATH') || exit;

$router->get('/countries', function ($req) use ($og) {
  $locale = strtolower(trim((string) $req->query('locale', ''))) ?: $og->lang->locale();
  $paises = $og->country->all($locale, (string) $req->query('region', ''));

  $codes = trim((string) $req->query('codes', ''));
  if ($codes !== '') {
    $pedidos = array_flip(array_map(static fn ($c) => strtoupper(trim($c)), explode(',', $codes)));
    $paises  = array_values(array_filter($paises, static fn ($p) => isset($pedidos[$p['code']])));
  }

  $search = trim((string) $req->query('search', ''));
  if ($search !== '') {
    $paises = array_values(array_filter(
      $paises,
      static fn ($p) => $og->str->containsAllWords($search, $p['name'] . ' ' . $p['code'])
    ));
  }

  return ['countries' => array_map(static fn ($p) => [
    'value' => $p['code'],
    'label' => $p['name'] . ' (' . $p['offset'] . ')',
  ] + $p, $paises)];
})->middleware('auth');
