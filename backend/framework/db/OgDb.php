<?php

defined('ABSPATH') || exit;

final class OgDb {

  private const LOG = ['layer' => 'framework', 'module' => 'db'];

  public const TIMEOUT = 3024;

  private OgWpdbDriver|OgPdoDriver|null $driver = null;

  private ?array $cfg = null;

  private ?int $slowMs = null;

  private ?int $timeoutMs = null;

  private static array $mariadb = [];

  private string $timezone = 'UTC';

  public function __construct(
    private readonly Og $og,
    private readonly ?array $configOverride = null,
  ) {}

  public function table(string $table, ?string $scope = null): OgQuery {
    require_once Og::framework('db/OgQuery.php');
    return new OgQuery($this, $table, $this->prefixFor($scope));
  }

  public function prefixFor(?string $scope = null): string {
    $base = $this->config()['prefix'];

    if ($scope !== 'app' || !Og::isWordPress()) {
      return $base;
    }

    return $base . str_replace('-', '_', $this->og->short()) . '_';
  }

  public function raw(string $sql, array $binds = []): array|int {
    $stmt = $this->run($sql, $binds);
    return $stmt->columnCount() > 0 ? $stmt->fetchAll() : $stmt->rowCount();
  }

  private static array $stats = ['count' => 0, 'ms' => 0.0, 'sql' => []];

  private static function tally(string $sql, float $ms): void {
    self::$stats['count']++;
    self::$stats['ms'] += $ms;
    $key = substr(preg_replace('/\s+/', ' ', $sql), 0, 160);
    if (isset(self::$stats['sql'][$key]) || count(self::$stats['sql']) < 500) {
      self::$stats['sql'][$key] = (self::$stats['sql'][$key] ?? 0) + 1;
    }
  }

  public static function stats(): array {
    return self::$stats;
  }

  public function volume(string $where, ?array $since = null): array {
    $since ??= ['count' => 0, 'ms' => 0.0, 'sql' => []];
    $n  = self::$stats['count'] - $since['count'];
    $ms = round(self::$stats['ms'] - $since['ms'], 1);
    $max = (int) ($this->config()['max_queries'] ?? $this->og->config('database.max_queries', 0));
    if ($max > 0 && $n > $max) {
      $delta = [];
      foreach (self::$stats['sql'] as $sql => $c) {
        $d = $c - ($since['sql'][$sql] ?? 0);
        if ($d > 1) {
          $delta[$sql] = $d;
        }
      }
      arsort($delta);
      $this->og->log->warning('demasiadas consultas (¿N+1?)', [
        'where' => $where, 'queries' => $n, 'ms' => $ms, 'max' => $max,
        'repeated' => array_slice($delta, 0, 3, true),
      ], self::LOG);
    }
    return ['queries' => $n, 'ms' => $ms];
  }

  public function run(string $sql, array $binds = []): object {
    try {
      $driver = $this->driver();

      $slow = $this->slowMs();
      $t0   = microtime(true);
      $stmt = $driver->run($this->capTime($sql), $binds);
      $ms = (microtime(true) - $t0) * 1000;
      self::tally($sql, $ms);
      if ($slow > 0) {
        $this->checkSlow($sql, $ms, $slow);
      }
      return $stmt;
    } catch (\InvalidArgumentException $e) {
      throw $e;
    } catch (\Throwable $e) {
      if (preg_match('/maximum statement execution time|max_statement_time|execution time limit/i', $e->getMessage())) {
        $this->og->log->warning('consulta cortada por tiempo', ['limit_ms' => $this->timeoutMs(), 'sql' => $sql], self::LOG);
        throw new RuntimeException('Error de base de datos: la consulta pasó del tope de ' . $this->timeoutMs() . ' ms', self::TIMEOUT, $e); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
      }
      $this->og->log->error('SQL error', [
        'error' => $e->getMessage(), 'sql' => $sql,
      ], self::LOG);
      throw new RuntimeException('Error de base de datos: ' . $e->getMessage(), 0, $e); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }
  }

  private function checkSlow(string $sql, float $ms, int $limit): void {
    if ($ms < $limit) {
      return;
    }
    $this->og->log->warning('consulta lenta', [
      'ms' => round($ms), 'limit_ms' => $limit, 'sql' => $sql,
    ], self::LOG);
  }

  private function slowMs(): int {
    return $this->slowMs ??= (int) ($this->config()['slow_ms']
      ?? $this->og->config('database.slow_ms', 0));
  }

  private function timeoutMs(): int {
    return $this->timeoutMs ??= max(0, (int) ($this->config()['query_timeout_ms']
      ?? $this->og->config('database.query_timeout_ms', 0)));
  }

  public function withTimeout(int $ms, callable $fn): mixed {
    $before          = $this->timeoutMs();
    $this->timeoutMs = max(0, $ms);
    try {
      return $fn($this);
    } finally {
      $this->timeoutMs = $before;
    }
  }

  private function capTime(string $sql): string {
    $ms = $this->timeoutMs();
    if ($ms <= 0 || !preg_match('/^\s*(SELECT|WITH)\b/i', $sql, $m, PREG_OFFSET_CAPTURE)
      || stripos($sql, 'MAX_EXECUTION_TIME') !== false || stripos($sql, 'max_statement_time') !== false) {
      return $sql;
    }
    if ($this->isMariaDb()) {
      return sprintf('SET STATEMENT max_statement_time=%.3F FOR ', $ms / 1000) . ltrim($sql);
    }
    $at = strtoupper($m[1][0]) === 'SELECT' ? $m[1][1] : self::topSelect($sql);
    return $at === null ? $sql : substr($sql, 0, $at + 6) . " /*+ MAX_EXECUTION_TIME({$ms}) */" . substr($sql, $at + 6);
  }

  private static function topSelect(string $sql): ?int {
    $depth = 0;
    $quote = '';
    for ($i = 0, $n = strlen($sql); $i < $n; $i++) {
      $c = $sql[$i];
      if ($quote !== '') {
        if ($c === '\\') {
          $i++;
        } elseif ($c === $quote) {
          $quote = '';
        }
      } elseif ($c === "'" || $c === '"' || $c === '`') {
        $quote = $c;
      } elseif ($c === '(') {
        $depth++;
      } elseif ($c === ')') {
        $depth--;
      } elseif ($depth === 0 && ($c === 'S' || $c === 's') && strncasecmp(substr($sql, $i, 6), 'SELECT', 6) === 0
        && !ctype_alnum($sql[$i - 1] ?? ' ') && !ctype_alnum($sql[$i + 6] ?? ' ')) {
        return $i;
      }
    }
    return null;
  }

  private function isMariaDb(): bool {
    $driver = $this->driver();
    $key    = spl_object_id($driver);
    return self::$mariadb[$key] ??= stripos($driver->serverInfo(), 'mariadb') !== false;
  }

  public function transaction(callable $callback): mixed {
    $driver = $this->driver();
    $driver->begin();
    try {
      $result = $callback($this);
      $driver->commit();
      return $result;
    } catch (\Throwable $e) {
      $driver->rollBack();
      $this->og->log->error('transacción revertida', ['error' => $e->getMessage()], self::LOG);
      throw $e;
    }
  }

  public function lastInsertId(): string {
    return $this->driver()->lastInsertId();
  }

  public function driver(): OgWpdbDriver|OgPdoDriver {
    if ($this->driver !== null) {
      return $this->driver;
    }
    if (Og::isWordPress() && $this->configOverride === null && isset($GLOBALS['wpdb'])) {
      require_once __DIR__ . '/OgWpdbDriver.php';
      return $this->driver = new OgWpdbDriver();
    }
    require_once __DIR__ . '/OgPdoDriver.php';
    return $this->driver = new OgPdoDriver($this->config());
  }

  public function setTimezone(string $tz): self {
    $this->timezone = $this->validTz($tz);
    return $this;
  }

  public function timezone(): string {
    return $this->timezone;
  }

  public function tzOffset(?string $tz = null): string {
    $tz  = $tz !== null ? $this->validTz($tz) : $this->timezone;
    $sec = $this->og->country->zone($tz)->getOffset(new \DateTime('now', new \DateTimeZone('UTC')));
    $sign = $sec < 0 ? '-' : '+';
    $sec  = abs($sec);
    return sprintf('%s%02d:%02d', $sign, intdiv($sec, 3600), intdiv($sec % 3600, 60));
  }

  private function validTz(string $tz): string {
    try {
      new \DateTimeZone($tz);
      return $tz;
    } catch (\Exception $e) {
      $this->og->log->warning('timezone inválida, usando UTC', ['tz' => $tz, 'error' => $e->getMessage()], self::LOG);
      return 'UTC';
    }
  }

  public function pdo(): object {
    $driver = $this->driver();
    if (!$driver instanceof OgPdoDriver) {
      throw new LogicException('pdo() no existe bajo WordPress: las consultas van por $wpdb (OgWpdbDriver).');
    }
    return $driver->pdo();
  }

  public function config(): array {
    if ($this->cfg !== null) {
      return $this->cfg;
    }

    if ($this->configOverride !== null) {
      $base = array_filter($this->og->config('database'), fn ($v) => !is_array($v));
      return $this->cfg = array_merge($base, $this->configOverride);
    }

    if (Og::isWordPress()) {
      $wpdb = $GLOBALS['wpdb'] ?? null;
      return $this->cfg = [
        'host'    => defined('DB_HOST') ? DB_HOST : '127.0.0.1',
        'name'    => defined('DB_NAME') ? DB_NAME : '',
        'user'    => defined('DB_USER') ? DB_USER : '',
        'pass'    => defined('DB_PASSWORD') ? DB_PASSWORD : '',
        'prefix'  => ($wpdb->prefix ?? '') . 'og_',
        'charset' => defined('DB_CHARSET') && DB_CHARSET ? DB_CHARSET : 'utf8mb4',
      ];
    }

    $cfg = $this->og->config('database');

    $env = Og::env();
    if (isset($cfg[$env]) && is_array($cfg[$env])) {
      $cfg = array_merge(array_filter($cfg, fn ($v) => !is_array($v)), $cfg[$env]);
    }

    return $this->cfg = $cfg;
  }
}

