<?php

defined('ABSPATH') || exit;

if (!isset($og) || !is_array($og)) {
  throw new RuntimeException('bootstrap/boot.php solo se arranca desde OG_Loader::boot().');
}

$instance = Og::open($og['slug'], $og['dir']);

if (Og::isWordPress()) {
  require_once Og::framework('core/OgResponse.php');
  require_once Og::framework('core/OgWp.php');
  OgWp::serve($instance, $og['file']);

  require_once $instance->appDir('extensions/analytics/wordpress.php');
}

