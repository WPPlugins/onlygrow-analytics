<?php

defined('ABSPATH') || exit;

final class OgConfig {

  private array $loaded = [];

  public function __construct(
    private readonly Og $og,
  ) {}

  public function get(string $key, mixed $default = null): mixed {
    $parts = explode('.', $key);
    $name  = array_shift($parts);
    $data  = $this->file($name);

    foreach ($parts as $part) {
      if (!is_array($data) || !array_key_exists($part, $data)) {
        return $default;
      }
      $data = $data[$part];
    }

    return $data;
  }

  public function has(string $key): bool {
    $missing = new stdClass();
    return $this->get($key, $missing) !== $missing;
  }

  public function set(string $key, mixed $value): void {
    $parts = explode('.', $key);
    $name  = array_shift($parts);

    $this->file($name);
    $ref = &$this->loaded[$name];

    foreach ($parts as $part) {
      if (!isset($ref[$part]) || !is_array($ref[$part])) {
        $ref[$part] = [];
      }
      $ref = &$ref[$part];
    }

    $ref = $value;
  }

  private function file(string $name): array {
    if (isset($this->loaded[$name])) {
      return $this->loaded[$name];
    }

    if (!preg_match('#^[A-Za-z0-9_]+$#', $name)) {
      throw new InvalidArgumentException("Nombre de config inválido: '{$name}'."); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }

    $merged = [];
    $found  = false;

    $layers = [Og::framework(), $this->og->middleDir(), $this->og->appDir()];

    foreach ($layers as $dir) {
      $file = "{$dir}/config/{$name}.php";

      if (!is_file($file)) {
        continue;
      }

      $data = require $file;

      if (!is_array($data)) {
        throw new RuntimeException("{$file} debe devolver un array, devolvió " . get_debug_type($data) . '.'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
      }

      $merged = self::merge($merged, $data);
      $found  = true;
    }

    if (!$found) {
      throw new RuntimeException(
        "No hay config '{$name}' para el plugin '{$this->og->slug()}'. " . // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
        "Buscado como config/{$name}.php en framework, middle y app." // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
      );
    }

    return $this->loaded[$name] = $merged;
  }

  private static function merge(array $base, array $over): array {
    foreach ($over as $key => $value) {
      $base[$key] = is_array($value) && !array_is_list($value)
                 && isset($base[$key]) && is_array($base[$key])
        ? self::merge($base[$key], $value)
        : $value;
    }
    return $base;
  }
}

