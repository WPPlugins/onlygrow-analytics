<?php

defined('ABSPATH') || exit;

if (!isset($og) || !is_array($og)) {
  throw new RuntimeException('framework/boot.php solo se arranca desde OG_Loader::boot().');
}

require_once __DIR__ . '/core/Og.php';

$version = require __DIR__ . '/version.php';

if ($version !== $og['version']) {
  Og::devWarning('OG_Loader::boot', "El plugin '{$og['slug']}' declaró el framework v{$og['version']} pero backend/framework/ "
    . "contiene la v{$version}. La negociación de versión se hizo con un dato incorrecto.");
}

Og::bindFramework(__DIR__, $version);

require_once __DIR__ . '/core/functions.php';

require_once __DIR__ . '/compat/' . (Og::isWordPress() ? 'wordpress' : 'standalone') . '.php';

register_shutdown_function(static function (): void {
  $e = error_get_last();
  $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];
  if ($e === null || !in_array($e['type'], $fatal, true)) {
    return;
  }
  $og = Og::isWordPress() ? Og::serving() : Og::current();
  if ($og === null) {
    return;
  }

  if (str_contains($e['message'], 'Allowed memory size')) {
    @ini_set('memory_limit', (string) (memory_get_usage(true) + 96 * 1024 * 1024)); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- only after a fatal "memory exhausted" in our own request, to be able to log it.
  }
  @set_time_limit(10); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- only after a fatal in our own request, to be able to log it.

  try {
    $path = '';
    try { $path = $og->request()->method() . ' ' . $og->request()->path(); } catch (Throwable) {}
    $og->log->error('error fatal de PHP: ' . $e['message'], [
      'type' => $e['type'],
      'file' => str_replace($og->dir(), '', (string) $e['file']) . ':' . $e['line'],
      'path' => $path,
    ], ['layer' => 'framework', 'module' => 'fatal']);
  } catch (Throwable) {
  }

  if (!Og::isWordPress() && !headers_sent()) {
    while (ob_get_level() > 0) {
      ob_end_clean();
    }
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(Og::debug()
      ? ['error' => 'server_error', 'message' => $e['message'], 'file' => $e['file'] . ':' . $e['line']]
      : ['error' => 'server_error']);
  }
});
