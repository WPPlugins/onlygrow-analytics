<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;
use OgRequest;

final class UrlHelper implements OgAware {
  use OgAwareTrait;

  public function base(): string {
    if ((string) ($this->og->cache->ram()->get('og.remote_env') ?? '') !== '') {
      return rtrim((string) $this->og->config('app.url', ''), '/');
    }
    if (Og::isWordPress() && function_exists('rest_url')) {
      return rtrim((string) rest_url($this->og->restNamespace()), '/');
    }
    return rtrim($this->og->request()->baseUrl() ?: (string) $this->og->config('app.url', ''), '/');
  }

  public function to(string $path, array $query = []): string {
    return $this->withQuery($this->base() . '/' . ltrim($path, '/'), $query);
  }

  public function signed(string $path, array $query = [], int $ttl = 3600): string {
    $query['expires'] = time() + max(1, $ttl);
    $query['signature'] = $this->signature('/' . trim($path, '/'), $query);
    return $this->to($path, $query);
  }

  public function hasValidSignature(OgRequest $req): bool {
    $query = (array) $req->query();
    $given = (string) ($query['signature'] ?? '');
    unset($query['signature']);
    if ($given === '' || (int) ($query['expires'] ?? 0) < time()) {
      return false;
    }
    return hash_equals($this->signature($req->path(), $query), $given);
  }

  private function signature(string $path, array $query): string {
    unset($query['signature']);
    ksort($query);
    $key = $this->og->config('app.key');
    $key = is_array($key) ? (string) ($key[0] ?? '') : (string) $key;
    if ($key === '') {
      throw new \RuntimeException("Url: falta 'app.key' para firmar enlaces (app/config/app.php).");
    }
    return hash_hmac('sha256', $path . '?' . http_build_query($query), hash('sha256', 'og-url-sign|' . $key, true));
  }

  public function normalize(?string $url): string {
    if ($url === null || $url === '') {
      return (string) $url;
    }
    $parts = explode('://', $url, 2);
    if (count($parts) === 2) {
      [$scheme, $rest] = $parts;
      $rest = rtrim(preg_replace('#/+#', '/', $rest), '/');
      return "{$scheme}://{$rest}";
    }
    return rtrim(preg_replace('#/+#', '/', $url), '/');
  }

  public function withQuery(string $url, array $params): string {
    if ($params === []) {
      return $url;
    }
    $qs = http_build_query($params);
    if ($qs === '') {
      return $url;
    }
    return $url . (str_contains($url, '?') ? '&' : '?') . $qs;
  }

  public function isValid(?string $url): bool {
    return $url !== null && filter_var($url, FILTER_VALIDATE_URL) !== false;
  }

  public function domain(?string $url): ?string {
    if ($url === null || $url === '') {
      return null;
    }
    return wp_parse_url($url, PHP_URL_HOST) ?: null;
  }

  public function join(string ...$segments): string {
    $joined = implode('/', array_map(static fn($s) => trim($s, '/'), $segments));
    return $this->normalize($joined);
  }
}

