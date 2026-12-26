<?php

defined('ABSPATH') || exit;

function onlygrow_analytics_icon(string $name, int $size = 16): string {
  $map = [
    'eye' => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3.5"/>'
      . '<circle cx="12" cy="12" r="1.3" fill="currentColor" stroke="none"/>',
  ];
  if (!isset($map[$name])) {
    return '';
  }
  return '<svg class="oga-icon oga-icon-' . esc_attr($name) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24"'
    . ' fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"'
    . ' aria-hidden="true" focusable="false">' . $map[$name] . '</svg>';
}

function onlygrow_analytics_menu_icon(): string {
  return 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjkgMCAyMzggMjM4Ij48cGF0aCBmaWxsPSIjYTdhYWFkIiBmaWxsLXJ1bGU9ImV2ZW5vZGQiIGQ9Ik0yNiwxMiBMMTI4LDY2IEwyMzAsMTIgTDIyMiwxMzAgTDEyOCwyMjYgTDM0LDEzMFogTTY4LDgwIEwxMjgsMTE4IEwxODgsODAgTDE3OCwxMzggTDEyOCwxODIgTDc4LDEzOFoiLz48L3N2Zz4=';
}

function onlygrow_analytics_icon_kses(): array {
  $common = ['fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true];
  return [
    'svg'    => $common + ['class' => true, 'width' => true, 'height' => true, 'viewbox' => true, 'aria-hidden' => true, 'focusable' => true],
    'path'   => $common + ['d' => true],
    'circle' => $common + ['cx' => true, 'cy' => true, 'r' => true],
  ];
}

