<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers\History;

defined('ABSPATH') || exit;

use Og;

abstract class Source {

  public function __construct(protected readonly Og $og) {}

  abstract public function slug(): string;
  abstract public function name(): string;
  abstract protected function tables(): array;
  abstract public function range(): ?array;
  abstract public function day(string $day, string $from, string $to): array;

  public function available(): bool {
    foreach ($this->tables() as $t) {
      if (!$this->exists($t)) {
        return false;
      }
    }
    return (bool) $this->q('SELECT 1 AS x FROM ' . $this->t($this->tables()[0]) . ' LIMIT 1');
  }

  protected bool $unprefixed = false;

  protected function t(string $name): string {
    global $wpdb;
    return $this->unprefixed ? $name : ($wpdb->prefix ?? 'wp_') . $name;
  }

  protected function exists(string $name): bool {
    return (bool) $this->q('SHOW TABLES LIKE ?', [$this->t($name)]);
  }

  protected function q(string $sql, array $binds = []): array {
    return $this->og->db->raw($sql, $binds);
  }

  protected function dayOf(int $ts): string {
    return (new \DateTimeImmutable('@' . $ts))->setTimezone($this->og->helper('analytics:time')->dayZone())->format('Y-m-d');
  }

  protected function dayOfUtc(string $utc): string {
    return $this->dayOf((new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->getTimestamp());
  }

  protected function url(string $path): string {
    if ($path === '' || preg_match('#^https?://#i', $path)) {
      return $path;
    }
    return rtrim((string) home_url(), '/') . '/' . ltrim($path, '/');
  }

  protected function device(string $type, string $browser, string $os): array {
    $t = strtolower(trim($type));
    $type = match (true) {
      $t === '' => 'Unknown',
      str_contains($t, 'tablet') || $t === 'ipad' => 'Tablet',
      str_contains($t, 'mobile') || str_contains($t, 'phone') || $t === 'smartphone' => 'Mobile',
      str_contains($t, 'desktop') || $t === 'pc' => 'Desktop',
      str_contains($t, 'tv') => 'TV',
      str_contains($t, 'console') => 'Console',
      default => ucfirst($t),
    };
    $o = strtolower(trim($os));
    $os = match (true) {
      $o === '' => 'Unknown',
      str_contains($o, 'linux') && !str_contains($o, 'android') => 'Linux',
      str_contains($o, 'iphone') || $o === 'ios' => 'iOS',
      str_contains($o, 'ipad') => 'iPadOS',
      str_contains($o, 'mac') || str_contains($o, 'os x') => 'macOS',
      str_contains($o, 'windows') || preg_match('/^win(\d|nt|xp|dows)?/', $o) => 'Windows',
      str_contains($o, 'android') => 'Android',
      str_contains($o, 'chrome os') || $o === 'chromeos' => 'ChromeOS',
      default => trim($os),
    };
    $b = trim(preg_replace('/^(Google|Mozilla|Microsoft|Apple)\s+|\s+Mobile(\s+iOS)?$|^Mobile\s+/i', '', trim($browser)));
    $b = match (strtolower($b)) {
      'samsung browser' => 'Samsung Internet', 'internet explorer' => 'IE', 'edge' => 'Edge',
      'headlesschrome' => 'Headless Chrome', 'default browser', 'unknown browser' => 'Unknown',
      default => $b,
    };
    return ['type' => mb_substr($type, 0, 20), 'browser' => mb_substr($b !== '' ? $b : 'Unknown', 0, 40), 'os' => mb_substr($os, 0, 40)];
  }

  protected function uaDevice(string $ua): array {
    $d = $this->og->helper('analytics:device')->detect($ua);
    return $this->device((string) ($d['type'] ?? ''), (string) ($d['browser'] ?? ''), (string) ($d['os'] ?? ''));
  }
}

