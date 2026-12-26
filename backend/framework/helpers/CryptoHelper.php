<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;
use RuntimeException;

final class CryptoHelper implements OgAware {
  use OgAwareTrait;

  private const CIPHER   = 'aes-256-gcm';
  private const PREFIX   = 'v1:';
  private const IV_LEN   = 12;
  private const TAG_LEN  = 16;

  public function encrypt(string $plain): string {
    $key = $this->keys()[0];
    $iv  = random_bytes(self::IV_LEN);
    $tag = '';

    $cipher = openssl_encrypt($plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG_LEN);
    if ($cipher === false) {
      throw new RuntimeException('Crypto: openssl_encrypt falló');
    }

    return self::PREFIX . base64_encode($iv . $tag . $cipher);
  }

  public function decrypt(string $payload): ?string {
    if (!str_starts_with($payload, self::PREFIX)) {
      return null;
    }

    $raw = base64_decode(substr($payload, strlen(self::PREFIX)), true);
    if ($raw === false || strlen($raw) < self::IV_LEN + self::TAG_LEN) {
      return null;
    }

    $iv     = substr($raw, 0, self::IV_LEN);
    $tag    = substr($raw, self::IV_LEN, self::TAG_LEN);
    $cipher = substr($raw, self::IV_LEN + self::TAG_LEN);

    foreach ($this->keys() as $key) {
      $plain = openssl_decrypt($cipher, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
      if ($plain !== false) {
        return $plain;
      }
    }
    return null;
  }

  public function isEncrypted(string $payload): bool {
    return str_starts_with($payload, self::PREFIX);
  }

  private function keys(): array {
    $configured = $this->og->config('app.key');

    if (is_string($configured)) {
      $configured = [$configured];
    }
    $configured = array_filter((array) $configured, fn($k) => is_string($k) && $k !== '');

    if ($configured === []) {
      throw new RuntimeException(
        "Crypto: falta 'app.key' en config. Define una llave fija en app/config/app.php."
      );
    }

    return array_map(fn($k) => hash('sha256', $k, true), array_values($configured));
  }
}

