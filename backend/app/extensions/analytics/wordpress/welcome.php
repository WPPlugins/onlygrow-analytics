<?php

defined('ABSPATH') || exit;

add_filter('onlygrow_analytics_notices', static function ($defs) use ($instance) {
  $id = '2026-10-20-welcome';
  if (!is_array($defs) || empty($defs[$id]['wizard']['steps'])) {
    return $defs;
  }
  $steps = &$defs[$id]['wizard']['steps'];
  $last  = count($steps) - 1;
  $steps[$last]['button']['href'] = home_url('/');
  $seen = json_decode((string) get_user_meta(get_current_user_id(), 'onlygrow_analytics_notices', true), true);
  if (!empty($seen[$id]['done']) || !empty($seen[$id]['dismissed'])) {
    return $defs;
  }
  try {
    $found = $instance->handler('analytics:history')->found();
  } catch (Throwable $e) {
    $found = null;
  }
  if ($found) {
    $w = static fn (string $k): string => '{{analytics.welcome.' . $k . '}}';
    $steps[$last] = [
      'image'     => 'extensions/analytics/assets/img/welcome/welcome-h.webp', 'image_alt' => $w('h_img'), 'title' => $w('h_title'), 'text' => $w('h_text'), 'quote' => $w('h_quote'),
      'params'    => ['plugin' => $found['name'], 'since' => wp_date('F Y', strtotime($found['from'] . ' 12:00:00'))],
      'points'    => [$w('h_p1'), $w('h_p2'), $w('h_p3')],
      'button'    => ['label' => $w('h_button'), 'href' => '#/history'],
      'later'     => ['label' => $w('h_later'), 'href' => '#/dashboard'],
    ];
  }
  $compare = onlygrow_analytics_compare_step($instance);
  if ($compare) {
    $at = count($steps) - 1;
    foreach ($steps as $i => $s) {
      if (!empty($s['consent'])) {
        $at = $i;
        break;
      }
    }
    array_splice($steps, $at, 0, [$compare]);
  }
  return $defs;
});

function onlygrow_analytics_compare_step(Og $instance): ?array {
  $data = json_decode((string) file_get_contents($instance->appDir('config/import-from-other-plugins.json')), true);
  if (!is_array($data) || empty($data['features'])) {
    return null;
  }
  $active = array_map('dirname', (array) get_option('active_plugins', []));
  if (is_multisite()) {
    $active = array_merge($active, array_map('dirname', array_keys((array) get_site_option('active_sitewide_plugins', []))));
  }
  $cols  = [];
  $named = [];
  $other = false;
  foreach ((array) ($data['plugins'] ?? []) as $c) {
    if (!array_intersect((array) ($c['plugins'] ?? []), $active)) {
      continue;
    }
    if (!empty($c['marks']) && count($cols) < 2) {
      $cols[]  = ['label' => (string) $c['name'], 'marks' => (array) $c['marks']];
      $named[] = (string) $c['name'];
    } elseif (empty($c['marks'])) {
      $other = true;
    }
  }
  if ((!$cols || $other) && count($cols) < 2) {
    $cols[] = ['label' => '{{analytics.compare.others}}', 'marks' => (array) ($data['typical'] ?? [])];
  }
  $rows = [];
  foreach ((array) $data['features'] as $f) {
    $rows[] = ['label' => '{{analytics.compare.f_' . $f . '}}', 'cells' => array_merge(['yes'], array_map(static fn ($c) => (string) ($c['marks'][$f] ?? 'no'), $cols))];
  }
  return [
    'title'  => $named ? '{{analytics.compare.title_named}}' : '{{analytics.compare.title}}',
    'text'   => $named ? '{{analytics.compare.text_named}}' : '{{analytics.compare.text}}',
    'params' => ['names' => implode(' & ', $named)],
    'table'  => ['columns' => array_merge(['OG Analytics'], array_column($cols, 'label')), 'rows' => $rows],
  ];
}

