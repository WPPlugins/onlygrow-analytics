<?php

defined('ABSPATH') || exit;

abstract class OgModel {

  protected static string $table = '';

  protected static string $primaryKey = 'id';

  protected static bool $softDeletes = false;

  protected static string $deletedAt = 'deleted_at';

  protected static bool $timestamps = true;

  protected static array $json = [];

  private static array $hooks = [];

  private static array $booted = [];

  private static array $watches = [];

  protected static function boot(): void {}

  private static function ensureBooted(): void {
    $class = static::class;
    if (!isset(self::$booted[$class])) {
      self::$booted[$class] = true;
      static::boot();
    }
  }

  protected static function hook(string $event, callable $fn): void {
    self::$hooks[static::class][$event][] = $fn;
  }

  protected static function watch(string $column, callable $fn, ?callable $when = null): void {
    self::$watches[static::class][$column][] = [$fn, $when];
  }

  protected static function fireHook(string $event, mixed $data = null, int|string|null $id = null): mixed {
    static::ensureBooted();
    foreach (self::$hooks[static::class][$event] ?? [] as $fn) {
      $result = $fn($data, $id);
      if ($result !== null) {
        $data = $result;
      }
    }
    return $data;
  }

  public static function baseQuery(): OgQuery {
    static::ensureBooted();
    return static::db()->table(static::table(), static::scope());
  }

  public static function scope(): ?string {
    return str_contains(static::class, '\\App\\') ? 'app' : null;
  }

  public static function query(): OgQuery {
    $q = static::baseQuery();
    return static::$softDeletes ? $q->whereNull(static::$deletedAt) : $q;
  }

  public static function withTrashed(): OgQuery {
    return static::baseQuery();
  }

  public static function onlyTrashed(): OgQuery {
    return static::baseQuery()->whereNotNull(static::$deletedAt);
  }

  public static function usesSoftDeletes(): bool {
    return static::$softDeletes;
  }

  public static function all(): array {
    return static::query()->get();
  }

  public static function find(int|string $id): ?array {
    $row = static::query()->find($id, static::$primaryKey);
    return $row !== null ? static::applyFound($row) : null;
  }

  public static function findMany(array $ids): array {
    $ids = array_values(array_unique(array_filter($ids)));
    $map = [];
    foreach (array_chunk($ids, 1000) as $chunk) {
      foreach (static::query()->whereIn(static::$primaryKey, $chunk)->get() as $row) {
        $map[$row[static::$primaryKey]] = static::applyFound($row);
      }
    }
    return $map;
  }

  public static function applyFound(array $row): array {
    return static::fireHook('after_find', self::decodeJson($row));
  }

  public static function create(array $data): string {
    return (string) static::save($data);
  }

  public static function save(array $data, int|string|null $id = null): string|int {
    $data    = static::fireHook('before_save', $data);
    $data    = self::encodeJson($data);
    $data    = self::stamp($data, $id === null);
    $watched = self::watchedBefore($data, $id);
    $result  = $id === null
      ? static::baseQuery()->insert($data)
      : static::baseQuery()->where(static::$primaryKey, $id)->update($data);
    static::fireHook('after_save', $result, $id ?? $result);
    self::fireWatches($watched, $data, $id ?? $result);
    return $result;
  }

  private static function watchedBefore(array $data, int|string|null $id): ?array {
    static::ensureBooted();
    $cols = array_values(array_intersect(array_keys(self::$watches[static::class] ?? []), array_keys($data)));
    if ($cols === [] || array_is_list($data)) {
      return null;
    }
    if ($id === null) {
      return array_fill_keys($cols, null);
    }
    $row = static::baseQuery()->select(...$cols)->where(static::$primaryKey, $id)->first();
    return $row === null ? null : $row;
  }

  private static function fireWatches(?array $before, array $data, int|string $id): void {
    foreach ($before ?? [] as $col => $old) {
      $new = $data[$col];
      if (self::sameValue($old, $new)) {
        continue;
      }
      foreach (self::$watches[static::class][$col] as [$fn, $when]) {
        if ($when === null || $when($old, $new, $id)) {
          $fn($old, $new, $id);
        }
      }
    }
  }

  private static function sameValue(mixed $a, mixed $b): bool {
    if ($a === null || $b === null) {
      return $a === $b;
    }
    if (is_bool($a)) { $a = (int) $a; }
    if (is_bool($b)) { $b = (int) $b; }
    if (is_numeric($a) && is_numeric($b)) {
      return $a + 0 == $b + 0;
    }
    return (string) $a === (string) $b;
  }

  private static function encodeJson(array $data): array {
    if (static::$json === [] || $data === []) {
      return $data;
    }
    $one = function (array $row): array {
      foreach (static::$json as $col) {
        if (isset($row[$col]) && is_array($row[$col])) {
          $row[$col] = json_encode($row[$col], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                                             | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        }
      }
      return $row;
    };
    return array_is_list($data) ? array_map($one, $data) : $one($data);
  }

  private static function decodeJson(array $row): array {
    foreach (static::$json as $col) {
      if (!isset($row[$col]) || !is_string($row[$col])) {
        continue;
      }
      if ($row[$col] === '') {
        $row[$col] = null;
        continue;
      }
      $decoded = json_decode($row[$col], true);
      if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
        static::og()->log->warning('columna JSON ilegible: se devuelve como texto', [
          'table' => static::table(), 'column' => $col, 'id' => $row[static::$primaryKey] ?? null,
          'error' => json_last_error_msg(),
        ], ['layer' => 'framework', 'module' => 'db']);
        continue;
      }
      $row[$col] = $decoded;
    }
    return $row;
  }

  private static function stamp(array $data, bool $insert): array {
    if (!static::$timestamps || $data === []) {
      return $data;
    }
    $col = $insert ? 'created_at' : 'updated_at';
    if (!in_array($col, static::baseQuery()->tableColumns(), true)) {
      return $data;
    }
    $now = static::og()->date->toMysql();
    if (array_is_list($data)) {
      return array_map(fn(array $row) => array_key_exists($col, $row) ? $row : $row + [$col => $now], $data);
    }
    return array_key_exists($col, $data) ? $data : $data + [$col => $now];
  }

  public static function delete(int|string $id): int {
    if (!static::$softDeletes) {
      return static::destroy($id);
    }
    static::fireHook('before_soft_delete', $id);
    $result = static::baseQuery()
      ->where(static::$primaryKey, $id)
      ->update([static::$deletedAt => static::og()->date->toMysql()]);
    static::fireHook('after_soft_delete', $result, $id);
    return $result;
  }

  public static function restore(int|string $id): int {
    static::fireHook('before_restore', $id);
    $result = static::baseQuery()
      ->where(static::$primaryKey, $id)
      ->update([static::$deletedAt => null]);
    static::fireHook('after_restore', $result, $id);
    return $result;
  }

  public static function destroy(int|string $id): int {
    static::fireHook('before_delete', $id);
    $result = static::baseQuery()->where(static::$primaryKey, $id)->delete();
    static::fireHook('after_delete', $result, $id);
    return $result;
  }

  public static function __callStatic(string $method, array $args): mixed {
    return static::query()->$method(...$args);
  }

  public static function primaryKey(): string {
    return static::$primaryKey;
  }

  public static function table(): string {
    if (static::$table !== '') {
      return static::$table;
    }
    $short = (new \ReflectionClass(static::class))->getShortName();
    $base  = preg_replace('/Model$/', '', $short);
    $snake = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $base));
    return str_ends_with($snake, 's') ? $snake : $snake . 's';
  }

  public static function og(): Og {
    $root = strtok(static::class, '\\');

    foreach (Og::all() as $instance) {
      if ($instance->ns() === $root) {
        return $instance;
      }
    }

    return Og::current() ?? og();
  }

  public static function db(): OgDb {
    return static::og()->db();
  }
}

