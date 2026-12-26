<?php

defined('ABSPATH') || exit;

require_once __DIR__ . '/OgResponse.php';

if (!class_exists('log', false)) {
  class log {
    public static function __callStatic(string $method, array $args): mixed {
      return o()->log->$method(...$args);
    }
  }
}

if (!class_exists('request', false)) {
  class request {
    public static function __callStatic(string $method, array $args): mixed {
      return o()->request()->$method(...$args);
    }
  }
}
if (!function_exists('request')) {
  function request(): OgRequest {
    return o()->request();
  }
}

if (!class_exists('response', false)) {
  class response {
    public static function __callStatic(string $method, array $args): mixed {
      return OgResponse::$method(...$args);
    }
    public function __call(string $method, array $args): mixed {
      return OgResponse::$method(...$args);
    }
  }
}
if (!function_exists('response')) {
  function response(): response {
    static $proxy = null;
    return $proxy ??= new response();
  }
}

if (!class_exists('router', false)) {
  class router {
    public static function __callStatic(string $method, array $args): mixed {
      return o()->router()->$method(...$args);
    }
  }
}
if (!function_exists('router')) {
  function router(): OgRouter {
    return o()->router();
  }
}

if (!class_exists('db', false)) {
  class db {
    public static function __callStatic(string $method, array $args): mixed {
      return o()->db()->$method(...$args);
    }
  }
}
if (!function_exists('db')) {
  function db(): OgDb {
    return o()->db();
  }
}

