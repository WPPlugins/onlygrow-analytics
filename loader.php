<?php

if (class_exists('OG_Loader', false)) {
  return;
}

class OG_Loader {

  const CONTRACT = 1;

  const PHP_MIN = '8.1';

  private static $registry   = array();
  private static $booted     = false;
  private static $scheduled  = false;
  private static $active     = null;
  private static $rejected   = array();

  public static function register($plugin) {
    foreach (array('slug', 'file', 'version') as $key) {
      if (empty($plugin[$key])) {
        _doing_it_wrong('OG_Loader::register', esc_html("OG_Loader::register() requiere '{$key}'."), '');
        return;
      }
    }

    if (isset(self::$registry[$plugin['slug']])) {
      return;
    }

    $dir = dirname($plugin['file']);

    self::$registry[$plugin['slug']] = array(
      'slug'      => $plugin['slug'],
      'file'      => $plugin['file'],
      'dir'       => $dir,
      'version'   => $plugin['version'],
      'min'       => isset($plugin['min']) ? $plugin['min'] : $plugin['version'],
      'max'       => isset($plugin['max']) ? $plugin['max'] : null,
      'framework' => isset($plugin['framework']) ? $plugin['framework'] : $dir . '/backend/framework/boot.php',
      'boot'      => isset($plugin['boot'])      ? $plugin['boot']      : $dir . '/backend/bootstrap/boot.php',
    );

    if (self::isWordPress() && !self::$scheduled) {
      self::$scheduled = true;
      add_action('plugins_loaded', array('OG_Loader', 'boot'), -PHP_INT_MAX);
    }
  }

  public static function boot() {
    if (self::$booted || !self::$registry) {
      return;
    }
    self::$booted = true;

    if (version_compare(PHP_VERSION, self::PHP_MIN, '<')) {
      self::phpTooOld();
      return;
    }

    $winner = null;
    foreach (self::$registry as $plugin) {
      if ($winner === null || version_compare($plugin['version'], $winner['version'], '>')) {
        $winner = $plugin;
      }
    }

    $compatible = array();
    foreach (self::$registry as $plugin) {
      if (self::supports($plugin, $winner['version'])) {
        $compatible[] = $plugin;
      } else {
        self::$rejected[] = $plugin;
      }
    }

    if (!self::supports($winner, $winner['version']) || !is_readable($winner['framework'])) {
      self::$rejected = array_values(self::$registry);
      self::$active   = null;
      self::report();
      return;
    }

    self::$active = $winner;

    self::load($winner['framework'], $winner);

    foreach ($compatible as $plugin) {
      if (is_readable($plugin['boot'])) {
        self::load($plugin['boot'], $plugin);
      }
    }

    self::report();
  }

  private static function load($og_file, $og) {
    require_once $og_file;
  }

  private static function supports($plugin, $frameworkVersion) {
    if (version_compare($frameworkVersion, $plugin['min'], '<')) {
      return false;
    }
    if ($plugin['max'] !== null && version_compare($frameworkVersion, $plugin['max'], '>=')) {
      return false;
    }
    return true;
  }

  public static function active() {
    return self::$active;
  }

  public static function rejected() {
    return self::$rejected;
  }

  public static function isWordPress() {
    return defined('ABSPATH') && function_exists('add_action');
  }

  private static function report() {
    if (!self::$rejected || !self::isWordPress()) {
      return;
    }

    $active = self::$active;

    add_action('admin_notices', function () use ($active) {
      foreach (OG_Loader::rejected() as $plugin) {
        $range = $plugin['max'] === null
          ? '>= ' . $plugin['min']
          : '>= ' . $plugin['min'] . ' y < ' . $plugin['max'];

        echo '<div class="notice notice-error"><p><strong>' . esc_html($plugin['slug']) . '</strong> '
           . 'no se ha cargado: necesita el framework OnlyGrow ' . esc_html($range) . ', '
           . 'pero este sitio está usando la versión '
           . esc_html($active ? $active['version'] : 'desconocida')
           . '. Actualiza el plugin.</p></div>';
      }
    });
  }

  private static function phpTooOld() {
    $message = 'OnlyGrow requiere PHP ' . self::PHP_MIN . ' o superior. Esta instalación usa PHP ' . PHP_VERSION . '.';

    if (self::isWordPress()) {
      add_action('admin_notices', function () use ($message) {
        echo '<div class="notice notice-error"><p>' . esc_html($message) . '</p></div>';
      });
      return;
    }

    http_response_code(500);
    echo '<h1>PHP no soportado</h1><p>' . esc_html($message) . '</p>';
    exit;
  }

  private function __construct() {}
}
