<?php

defined('ABSPATH') || exit;

if (!function_exists('og_move_uploaded_file')) {
  function og_move_uploaded_file(string $tmp, string $dest, array $upload = []): bool {
    if (!function_exists('wp_handle_upload')) {
      require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    $dir  = dirname($dest);
    $name = basename($dest);
    $file = $upload + ['tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK];
    $file['tmp_name'] = $tmp;
    $file['name']     = $name;
    $file['size'] = (int) ($upload['size'] ?? filesize($tmp));

    $toDir = static function (array $u) use ($dir): array {
      return array_merge($u, ['path' => $dir, 'subdir' => '', 'basedir' => $dir, 'error' => false]);
    };
    add_filter('upload_dir', $toDir);
    $res = wp_handle_upload($file, [
      'test_form'                => false,
      'unique_filename_callback' => static fn ($d, $n, $ext) => $name,
    ]);
    remove_filter('upload_dir', $toDir);

    return empty($res['error']) && is_file($dest);
  }
}
