<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class FaviconHandler implements OgAware {
  use OgAwareTrait;

  public const DIR = 'analytics/favicons';
  private const LIMIT = 100;
  private const DAYS = 30;
  private const RETRY_DAYS = 30;
  private const BUDGET = 8.0;
  private const TIMEOUT = 4;
  private const MAX_HTML = 200 * 1024;
  private const MAX_ICON = 100 * 1024;
  private const FAILED = 'failed.json';
  private const MAGIC = ["\x89PNG" => 'png', "\x00\x00\x01\x00" => 'ico', 'GIF8' => 'gif', "\xFF\xD8\xFF" => 'jpg'];

  private ?array $index = null;

  public function run(bool $force = false): array {
    $traffic = $this->og->handler('analytics:traffic');
    if (!function_exists('wp_remote_get') || !(bool) apply_filters('onlygrow_analytics_fetch_favicons', true)) {
      return ['skipped' => 'off'];
    }
    if (!$force && !$traffic->quietDue('favicons')) {
      return ['skipped' => 'not_due'];
    }
    $dir = $this->og->uploads(self::DIR);
    wp_mkdir_p($dir);
    $failed = (array) $this->og->file->disk('uploads')->json(self::DIR . '/' . self::FAILED, []);
    $failed = array_filter($failed, static fn ($ts) => (int) $ts > time() - self::RETRY_DAYS * 86400);
    $have   = $this->index();
    $t0     = microtime(true);
    $fetched = $fails = $pending = 0;
    foreach ($this->candidates() as $domain) {
      $key = md5($domain);
      if (isset($have[$key]) || isset($failed[$key])) {
        continue;
      }
      if (microtime(true) - $t0 > self::BUDGET) {
        $pending++;
        continue;
      }
      if ($this->fetch($domain, $dir . '/' . $key)) {
        $fetched++;
      } else {
        $failed[$key] = time();
        $fails++;
      }
    }
    $this->og->file->disk('uploads')->putJson(self::DIR . '/' . self::FAILED, $failed);
    $this->index = null;
    if (!$pending) {
      $traffic->quietDone('favicons');
    }
    return ['done' => !$pending, 'fetched' => $fetched, 'failed' => $fails, 'pending' => $pending];
  }

  public function url(string $domain): ?string {
    $domain = strtolower(trim($domain));
    if ($domain === '' || !function_exists('wp_upload_dir')) {
      return null;
    }
    $file = $this->index()[md5($domain)] ?? null;
    return $file ? onlygrow_analytics_uploads_url($this->og->uploads(self::DIR . '/' . $file)) : null;
  }

  private function index(): array {
    if ($this->index === null) {
      $this->index = [];
      foreach ($this->og->file->files($this->og->uploads(self::DIR), '*.*') as $f) {
        $name = basename($f);
        if (preg_match('/^([a-f0-9]{32})\.(png|ico|gif|jpg|webp)$/', $name, $m)) {
          $this->index[$m[1]] = $name;
        }
      }
    }
    return $this->index;
  }

  private function candidates(): array {
    $p = $this->og->db->prefixFor('app');
    $rows = $this->og->db->raw("SELECT LOWER(r.domain) AS d, COUNT(*) AS n FROM {$p}sessions s JOIN {$p}referrers r ON r.id = s.referrer_id
      WHERE s.started_at >= ? AND s.flag = 0 AND r.domain <> '' AND r.full_url LIKE 'http%'
      GROUP BY d ORDER BY n DESC LIMIT " . (self::LIMIT * 2), [$this->og->date->toMysql('@' . (time() - self::DAYS * 86400))]);
    $known = array_map(static fn ($s) => $s[1], $this->og->helper('analytics:source')::SOURCES);
    $out   = [];
    foreach ($rows as $r) {
      $d = preg_replace('/^www\./', '', (string) $r['d']);
      if (!preg_match('/^([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $d) || isset($out[$d])) {
        continue;
      }
      foreach ($known as $pattern) {
        if (preg_match('/' . $pattern . '/', $d) || preg_match('/' . $pattern . '/', 'www.' . $d)) {
          continue 2;
        }
      }
      $out[$d] = true;
      if (count($out) >= self::LIMIT) {
        break;
      }
    }
    return array_keys($out);
  }

  private function fetch(string $domain, string $base): bool {
    $home = "https://{$domain}/";
    $html = $this->get($home, self::MAX_HTML);
    $urls = [];
    if ($html !== null && preg_match_all('/<link\b[^>]*>/i', $html, $tags)) {
      foreach ($tags[0] as $tag) {
        if (preg_match('/\brel=["\']?([^"\'>]*)/i', $tag, $rel) && preg_match('/(^|\s)(shortcut\s+)?icon(\s|$)|apple-touch-icon/i', $rel[1])
          && preg_match('/\bhref=["\']?([^"\'\s>]+)/i', $tag, $href)) {
          $urls[] = $this->absolute(html_entity_decode($href[1]), $home);
        }
      }
    }
    $urls[] = $home . 'favicon.ico';
    foreach (array_slice(array_unique(array_filter($urls)), 0, 3) as $url) {
      $bin = $this->get($url, self::MAX_ICON);
      $ext = $bin !== null ? $this->type($bin) : null;
      if ($ext !== null) {
        return $this->og->file->write("{$base}.{$ext}", $bin);
      }
    }
    return false;
  }

  private function get(string $url, int $max): ?string {
    $res = wp_remote_get($url, [
      'timeout' => self::TIMEOUT, 'redirection' => 3, 'limit_response_size' => $max,
      'user-agent' => 'Mozilla/5.0 (compatible; OG-Analytics-Favicon/1.0; +' . home_url('/') . ')',
    ]);
    if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) !== 200) {
      return null;
    }
    $body = (string) wp_remote_retrieve_body($res);
    return $body !== '' && strlen($body) <= $max ? $body : null;
  }

  private function type(string $bin): ?string {
    foreach (self::MAGIC as $sig => $ext) {
      if (str_starts_with($bin, $sig)) {
        return $ext;
      }
    }
    return substr($bin, 0, 4) === 'RIFF' && substr($bin, 8, 4) === 'WEBP' ? 'webp' : null;
  }

  private function absolute(string $href, string $home): ?string {
    if (str_starts_with($href, '//')) {
      return 'https:' . $href;
    }
    if (preg_match('#^https?://#i', $href)) {
      return $href;
    }
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
      return null;
    }
    return rtrim($home, '/') . '/' . ltrim($href, '/');
  }
}

