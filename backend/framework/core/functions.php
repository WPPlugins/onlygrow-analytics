<?php

defined('ABSPATH') || exit;

if (!function_exists('og')) {
  function og(?string $slug = null): Og {
    return Og::get($slug);
  }
}

if (!Og::isWordPress() && !function_exists('o')) {
  function o(?string $slug = null): Og {
    return Og::get($slug);
  }
}

