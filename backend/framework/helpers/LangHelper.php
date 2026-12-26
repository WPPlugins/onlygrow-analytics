<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class LangHelper implements OgAware {
  use OgAwareTrait;

  private ?string $locale = null;

  private array $files = [];

  private array $warned = [];

  public function locale(): string {
    if ($this->locale === null) {
      $header = $this->og->request()->header('X-Lang');
      $this->locale = $this->isValidLocale($header)
        ? strtolower($header)
        : (string) $this->og->config('app.lang', 'en');
    }
    return $this->locale;
  }

  public function setLocale(string $locale): void {
    $this->locale = strtolower($locale);
  }

  public function get(string $key, array $replace = []): string {
    $active   = $this->locale();
    $fallback = (string) $this->og->config('app.fallback_lang', 'en');

    $text = $this->lookup($key, $active);
    if ($text === null && $fallback !== $active) {
      $text = $this->lookup($key, $fallback);
    }
    if ($text === null) {
      $this->warnOnce("missing:{$key}", 'traducción inexistente: se muestra la key', ['key' => $key, 'locale' => $active]);
      return $key;
    }

    foreach ($replace as $k => $v) {
      $text = str_replace('{' . $k . '}', (string) ($v ?? ''), $text);
    }
    if (preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', $text, $m)) {
      $this->warnOnce("vars:{$key}", 'traducción con variables sin reemplazar', ['key' => $key, 'faltan' => array_values(array_unique($m[1]))]);
    }
    return $text;
  }

  private function warnOnce(string $id, string $msg, array $ctx): void {
    if (isset($this->warned[$id])) {
      return;
    }
    $this->warned[$id] = true;
    $this->og->log->warning($msg, $ctx, ['layer' => 'framework', 'module' => 'lang']);
  }

  public function t(string $key, array $replace = []): string {
    return $this->get($key, $replace);
  }

  public function has(string $key): bool {
    return $this->lookup($key, $this->locale()) !== null
      || $this->lookup($key, (string) $this->og->config('app.fallback_lang', 'en')) !== null;
  }

  private function lookup(string $key, string $locale): ?string {
    $parts = explode('.', $key);
    $file  = array_shift($parts);
    $data  = $this->file($file, $locale);

    foreach ($parts as $segment) {
      if (!is_array($data) || !array_key_exists($segment, $data)) {
        return null;
      }
      $data = $data[$segment];
    }
    return is_string($data) ? $data : null;
  }

  private function file(string $file, string $locale): array {
    if (isset($this->files[$locale][$file])) {
      return $this->files[$locale][$file];
    }
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $file)) {
      return $this->files[$locale][$file] = [];
    }

    $merged = [];
    $bases = [Og::framework('lang'), $this->og->middleDir('lang'), $this->og->appDir('lang')];
    foreach ($this->og->activeExtensions() as $ext) {
      $bases[] = $this->og->appDir("extensions/{$ext}/lang");
    }
    foreach ($bases as $base) {
      $path = "{$base}/{$locale}/{$file}.php";
      if (is_file($path)) {
        $arr = require $path;
        if (is_array($arr)) {
          $merged = array_replace_recursive($merged, $arr);
        }
      }
    }
    return $this->files[$locale][$file] = $merged;
  }

  private function isValidLocale(?string $locale): bool {
    return $locale !== null && preg_match('/^[A-Za-z]{2}(-[A-Za-z]{2})?$/', $locale) === 1;
  }
}

