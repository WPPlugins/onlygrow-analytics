<?php

defined('ABSPATH') || exit;

final class OgWpdbDriver {

  private \wpdb $wpdb;

  public function __construct() {
    $this->wpdb = $GLOBALS['wpdb'];
  }

  public function run(string $sql, array $binds): OgWpdbStatement {
    $parts = $binds ? self::bindPlaceholders($sql, $binds) : [$sql];
    $query = count($parts) > 1 ? $this->wpdb->prepare(...$parts) : $parts[0]; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- generic query layer: the SQL comes from the framework's query builder with every value as a bound placeholder.
    $suppress = $this->wpdb->suppress_errors(true);
    $result   = $this->wpdb->query($query); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the framework's single query point; values are bound through $wpdb->prepare() above.
    if ($result === false && self::returnsRows($sql) && stripos((string) $this->wpdb->last_error, 'MAX_JOIN_SIZE') !== false) {
      $big = $this->bigSelect($query);
      $this->wpdb->suppress_errors($suppress);
      return $big;
    }
    $this->wpdb->suppress_errors($suppress);
    if ($result === false) {
      throw new RuntimeException($this->wpdb->last_error !== '' ? $this->wpdb->last_error : 'query failed'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }
    if (self::returnsRows($sql)) {
      return new OgWpdbStatement(array_map(static fn ($row) => (array) $row, (array) $this->wpdb->last_result), 0, true);
    }
    return new OgWpdbStatement([], (int) $this->wpdb->rows_affected, false);
  }

  private function bigSelect(string $query): OgWpdbStatement {
    $this->wpdb->query('SET SESSION SQL_BIG_SELECTS = 1'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- session flag for this one retried SELECT; switched off again right after.
    $result = $this->wpdb->query($query); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the same already-prepared query, retried once.
    $error  = (string) $this->wpdb->last_error;
    $rows   = array_map(static fn ($row) => (array) $row, (array) $this->wpdb->last_result);
    $this->wpdb->query('SET SESSION SQL_BIG_SELECTS = 0'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- restores the session flag (it was off: that is why the SELECT failed).
    if ($result === false) {
      throw new RuntimeException($error !== '' ? $error : 'query failed'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }
    return new OgWpdbStatement($rows, 0, true);
  }

  public function begin(): void    { $this->wpdb->query('START TRANSACTION'); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control.
  public function commit(): void   { $this->wpdb->query('COMMIT'); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control.
  public function rollBack(): void { $this->wpdb->query('ROLLBACK'); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control.
  public function lastInsertId(): string { return (string) $this->wpdb->insert_id; }

  public function serverInfo(): string {
    return method_exists($this->wpdb, 'db_server_info') ? (string) $this->wpdb->db_server_info() : (string) $this->wpdb->db_version();
  }

  public static function bindPlaceholders(string $sql, array $binds): array {
    $binds = array_values($binds);
    $out = '';
    $vals = [];
    $i = 0;
    $quote = null;
    $len = strlen($sql);
    for ($p = 0; $p < $len; $p++) {
      $c = $sql[$p];
      if ($quote !== null) {
        $out .= $c === '%' ? '%%' : $c;
        if ($c === '\\' && $p + 1 < $len) {
          $p++;
          $out .= $sql[$p] === '%' ? '%%' : $sql[$p];
        } elseif ($c === $quote) {
          $quote = null;
        }
        continue;
      }
      if ($c === "'" || $c === '"' || $c === '`') {
        $quote = $c;
        $out .= $c;
      } elseif ($c === '%') {
        $out .= '%%';
      } elseif ($c === '?') {
        if (!array_key_exists($i, $binds)) {
          throw new InvalidArgumentException('Hay más ? en el SQL que valores en los binds.');
        }
        $v = $binds[$i++];
        if ($v === null) {
          $out .= 'NULL';
        } elseif (is_int($v) || is_bool($v)) {
          $out .= '%d';
          $vals[] = (int) $v;
        } else {
          $out .= '%s';
          $vals[] = (string) $v;
        }
      } else {
        $out .= $c;
      }
    }
    if ($i !== count($binds)) {
      throw new InvalidArgumentException('Hay más valores en los binds que ? en el SQL.');
    }
    return $vals ? array_merge([$out], $vals) : [str_replace('%%', '%', $out)];
  }

  private static function returnsRows(string $sql): bool {
    return (bool) preg_match('/^\s*(SET\s+STATEMENT\s+.+?\s+FOR\s+)?(\(\s*)*(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|WITH|VALUES|TABLE)\b/is', $sql);
  }
}

final class OgWpdbStatement {

  public function __construct(
    private readonly array $rows,
    private readonly int $affected,
    private readonly bool $hasResultSet,
  ) {}

  public function fetchAll(): array { return $this->rows; }

  public function fetchColumn(int $col = 0): mixed {
    if (!$this->rows) {
      return false;
    }
    $values = array_values($this->rows[0]);
    return $values[$col] ?? false;
  }

  public function rowCount(): int { return $this->hasResultSet ? count($this->rows) : $this->affected; }

  public function columnCount(): int { return $this->hasResultSet ? max(1, count($this->rows[0] ?? [])) : 0; }
}

