<?php
namespace OnlyGrow\Helpers\Http;

defined('ABSPATH') || exit;

final class OgWpHttpTransport {

  private static array $tempFiles = [];

  public function send(array $r): array {
    $args = [
      'method'      => $r['method'],
      'timeout'     => $r['timeout'],
      'sslverify'   => $r['ssl_verify'],
      'redirection' => $r['follow'] ? $r['max_redirects'] : 0,
      'headers'     => self::headerMap($r['headers']),
    ];
    if ($r['body'] !== null) {
      $args['body'] = $r['body'];
    }
    if ($r['user_agent'] !== null) {
      $args['user-agent'] = $r['user_agent'];
    }
    $file = null;
    if ($r['stream']) {
      if (!function_exists('wp_tempnam')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
      }
      $file = wp_tempnam('og-http');
      $args['stream']   = true;
      $args['filename'] = $file;
      self::forgetLater($file);
    }

    $res = wp_remote_request($r['url'], $args);
    if (is_wp_error($res)) {
      return ['body' => null, 'stream' => null, 'status' => 0, 'error' => $res->get_error_message(), 'final' => $r['url']];
    }

    $status = (int) wp_remote_retrieve_response_code($res);
    $final  = $r['url'];
    if (isset($res['http_response']) && is_object($res['http_response']) && method_exists($res['http_response'], 'get_response_object')) {
      $final = (string) ($res['http_response']->get_response_object()->url ?? $r['url']);
    }

    $stream = null;
    if ($file !== null) {
      $stream = fopen($file, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- read-only handle on a temp file WordPress just downloaded; the caller streams it.
    }

    return [
      'body'   => $file === null ? (string) wp_remote_retrieve_body($res) : null,
      'stream' => $stream ?: null,
      'status' => $status,
      'error'  => null,
      'final'  => $final !== '' ? $final : $r['url'],
    ];
  }

  private static function headerMap(array $lines): array {
    $map = [];
    foreach ($lines as $line) {
      $pos = strpos((string) $line, ':');
      if ($pos !== false) {
        $map[trim(substr($line, 0, $pos))] = trim(substr($line, $pos + 1));
      }
    }
    return $map;
  }

  private static function forgetLater(string $file): void {
    if (self::$tempFiles === []) {
      register_shutdown_function(static function () {
        foreach (self::$tempFiles as $f) {
          wp_delete_file($f);
        }
      });
    }
    self::$tempFiles[] = $file;
  }
}

