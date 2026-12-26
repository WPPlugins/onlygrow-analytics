<?php

defined('ABSPATH') || exit;

final class OgQuery {

  private string $table;
  private array  $columns  = ['*'];
  private bool   $distinct = false;
  private array  $wheres   = [];
  private array  $joins    = [];
  private array  $groups   = [];
  private array  $havings  = [];
  private array  $orders   = [];
  private ?int   $limit    = null;
  private ?int   $offset   = null;
  private array  $rawSelects = [];
  private bool   $selectExplicit = false;
  private ?string $timezone = null;

  private static array $columnCache = [];

  public function __construct(
    private readonly OgDb $db,
    string $table,
    private readonly string $prefix = '',
  ) {
    $this->table = $this->prefixed($table);
  }

  private function prefixed(string $table): string {
    return str_starts_with($table, $this->prefix) ? $table : $this->prefix . $table;
  }

  public function select(string ...$cols): static {
    $c = clone $this; $c->columns = $cols ?: ['*']; $c->selectExplicit = true; return $c;
  }

  public function selectRaw(string $expr, array $binds = []): static {
    $c = clone $this;
    if (!$this->selectExplicit) { $c->columns = []; }
    $c->selectExplicit = true;
    $c->rawSelects[] = ['sql' => $expr, 'binds' => array_values($binds)];
    return $c;
  }

  public function whereRaw(string $expr, array $binds = [], string $bool = 'AND'): static {
    $c = clone $this;
    $c->wheres[] = ['sql' => $expr, 'binds' => array_values($binds), 'bool' => $bool];
    return $c;
  }

  public function groupByRaw(string $expr): static {
    $c = clone $this; $c->groups[] = $expr; return $c;
  }

  public function orderByRaw(string $expr): static {
    $c = clone $this; $c->orders[] = $expr; return $c;
  }

  public function usingTimezone(string $tz): static {
    $c = clone $this; $c->timezone = $tz; return $c;
  }

  public function tzExpr(string $col, ?string $tz = null): string {
    $offset = $this->db->tzOffset($tz ?? $this->timezone);
    return 'CONVERT_TZ(' . self::col($col) . ", '+00:00', '{$offset}')";
  }

  public function omit(string ...$omit): static {
    $keep = array_values(array_diff($this->tableColumns(), $omit));
    $c = clone $this;
    $c->columns = $keep !== [] ? $keep : ['*'];
    return $c;
  }

  public function distinct(bool $on = true): static {
    $c = clone $this; $c->distinct = $on; return $c;
  }

  public function where(string|Closure $col, mixed $op = null, mixed $val = null, string $bool = 'AND'): static {
    if ($col instanceof Closure) {
      return $this->whereNested($col, $bool);
    }
    if ($val === null && $op !== null) {
      $val = $op;
      $op  = '=';
    }
    $c = clone $this;
    $c->wheres[] = ['sql' => self::col($col) . " {$op} ?", 'binds' => [$val], 'bool' => $bool];
    return $c;
  }

  public function orWhere(string|Closure $col, mixed $op = null, mixed $val = null): static {
    return $this->where($col, $op, $val, 'OR');
  }

  private function whereNested(Closure $cb, string $bool): static {
    $group = clone $this;
    $group->wheres = [];
    $group = self::returned($cb($group), 'where(fn)');

    [$body, $binds] = self::compileConditions($group->wheres);
    if ($body === '') {
      return $this;
    }
    $c = clone $this;
    $c->wheres[] = ['sql' => "({$body})", 'binds' => $binds, 'bool' => $bool];
    return $c;
  }

  public function whereColumn(string $first, string $op, ?string $second = null, string $bool = 'AND'): static {
    if ($second === null) {
      $second = $op;
      $op     = '=';
    }
    $c = clone $this;
    $c->wheres[] = ['sql' => self::col($first) . " {$op} " . self::col($second), 'binds' => [], 'bool' => $bool];
    return $c;
  }

  public function orWhereColumn(string $first, string $op, ?string $second = null): static {
    return $this->whereColumn($first, $op, $second, 'OR');
  }

  public function whereLike(string $col, string $text, string $mode = 'contains', string $bool = 'AND'): static {
    $safe = addcslashes($text, '%_\\');
    $pattern = match ($mode) {
      'starts'   => $safe . '%',
      'ends'     => '%' . $safe,
      'contains' => '%' . $safe . '%',
      default    => throw new InvalidArgumentException("whereLike: modo '{$mode}' desconocido (contains|starts|ends)."), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    };
    return $this->where($col, 'LIKE', $pattern, $bool);
  }

  public function orWhereLike(string $col, string $text, string $mode = 'contains'): static {
    return $this->whereLike($col, $text, $mode, 'OR');
  }

  public function whereIn(string $col, array $vals, string $bool = 'AND'): static {
    if (!$vals) {
      $c = clone $this;
      $c->wheres[] = ['sql' => '1 = 0', 'binds' => [], 'bool' => $bool];
      return $c;
    }
    $ph = implode(', ', array_fill(0, count($vals), '?'));
    $c = clone $this;
    $c->wheres[] = ['sql' => self::col($col) . " IN ({$ph})", 'binds' => array_values($vals), 'bool' => $bool];
    return $c;
  }

  public function whereNull(string $col): static {
    $c = clone $this;
    $c->wheres[] = ['sql' => self::col($col) . ' IS NULL', 'binds' => [], 'bool' => 'AND'];
    return $c;
  }

  public function whereNotNull(string $col): static {
    $c = clone $this;
    $c->wheres[] = ['sql' => self::col($col) . ' IS NOT NULL', 'binds' => [], 'bool' => 'AND'];
    return $c;
  }

  public function whereNotIn(string $col, array $vals, string $bool = 'AND'): static {
    if (!$vals) {
      $c = clone $this;
      $c->wheres[] = ['sql' => '1 = 1', 'binds' => [], 'bool' => $bool];
      return $c;
    }
    $ph = implode(', ', array_fill(0, count($vals), '?'));
    $c = clone $this;
    $c->wheres[] = ['sql' => self::col($col) . " NOT IN ({$ph})", 'binds' => array_values($vals), 'bool' => $bool];
    return $c;
  }

  public function whereBetween(string $col, mixed $min, mixed $max, string $bool = 'AND'): static {
    $c = clone $this;
    $c->wheres[] = ['sql' => self::col($col) . ' BETWEEN ? AND ?', 'binds' => [$min, $max], 'bool' => $bool];
    return $c;
  }

  public function whereNotBetween(string $col, mixed $min, mixed $max, string $bool = 'AND'): static {
    $c = clone $this;
    $c->wheres[] = ['sql' => self::col($col) . ' NOT BETWEEN ? AND ?', 'binds' => [$min, $max], 'bool' => $bool];
    return $c;
  }

  public function join(string $table, string $first, string $op, string $second, string $type = 'INNER'): static {
    $c = clone $this;
    $c->joins[] = [
      'sql'   => strtoupper($type) . ' JOIN ' . self::col($this->prefixed($table))
               . ' ON ' . self::col($first) . " {$op} " . self::col($second),
      'binds' => [],
    ];
    return $c;
  }

  public function leftJoin(string $table, string $first, string $op, string $second): static {
    return $this->join($table, $first, $op, $second, 'LEFT');
  }

  public function rightJoin(string $table, string $first, string $op, string $second): static {
    return $this->join($table, $first, $op, $second, 'RIGHT');
  }

  public function on(string $col, mixed $op = null, mixed $val = null, string $bool = 'AND'): static {
    if ($val === null && $op !== null) {
      $val = $op;
      $op  = '=';
    }
    return $this->addOn(self::col($col) . " {$op} ?", [$val], $bool);
  }

  public function onColumn(string $first, string $op, ?string $second = null, string $bool = 'AND'): static {
    if ($second === null) {
      $second = $op;
      $op     = '=';
    }
    return $this->addOn(self::col($first) . " {$op} " . self::col($second), [], $bool);
  }

  private function addOn(string $sql, array $binds, string $bool): static {
    if (!$this->joins) {
      throw new RuntimeException('on()/onColumn() necesitan un join previo: encadénalos justo después de join()/leftJoin()/rightJoin().');
    }
    $c = clone $this;
    $i = array_key_last($c->joins);
    $c->joins[$i]['sql']   .= " {$bool} {$sql}";
    $c->joins[$i]['binds']  = array_merge($c->joins[$i]['binds'], $binds);
    return $c;
  }

  public function groupBy(string ...$cols): static {
    $c = clone $this;
    foreach ($cols as $col) { $c->groups[] = self::col($col); }
    return $c;
  }

  public function having(string $col, mixed $op = null, mixed $val = null, string $bool = 'AND'): static {
    if ($val === null && $op !== null) {
      $val = $op;
      $op  = '=';
    }
    $c = clone $this;
    $c->havings[] = ['sql' => self::col($col) . " {$op} ?", 'binds' => [$val], 'bool' => $bool];
    return $c;
  }

  public function orderBy(string $col, string $dir = 'ASC'): static {
    $dir = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
    $c = clone $this; $c->orders[] = self::col($col) . " {$dir}"; return $c;
  }

  public function orderByDesc(string $col): static { return $this->orderBy($col, 'DESC'); }

  public function latest(string $col = 'id'): static { return $this->orderBy($col, 'DESC'); }

  public function oldest(string $col = 'id'): static { return $this->orderBy($col, 'ASC'); }

  public function inRandomOrder(): static {
    $c = clone $this; $c->orders[] = 'RAND()'; return $c;
  }

  public function limit(int $n): static  { $c = clone $this; $c->limit = $n;  return $c; }
  public function offset(int $n): static { $c = clone $this; $c->offset = $n; return $c; }
  public function take(int $n): static   { return $this->limit($n); }
  public function skip(int $n): static   { return $this->offset($n); }

  public function when(mixed $cond, callable $cb, ?callable $default = null): static {
    if ($cond) {
      return self::returned($cb($this, $cond), 'when()');
    }
    if ($default !== null) {
      return self::returned($default($this, $cond), 'when()');
    }
    return $this;
  }

  private static function returned(mixed $result, string $where): static {
    if (!$result instanceof self) {
      throw new LogicException(
        "El callback de {$where} debe DEVOLVER el query (el builder es inmutable): " // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
        . "usa fn(\$q) => \$q->where(...), o `return \$q->where(...);`. Sin return, la condición se perdería."
      );
    }
    return $result;
  }

  public function get(): array {
    [$sql, $binds] = $this->compileSelect();
    return $this->db->run($sql, $binds)->fetchAll();
  }

  public function first(): ?array {
    $rows = $this->limit(1)->get();
    return $rows[0] ?? null;
  }

  public function find(int|string $id, string $key = 'id'): ?array {
    return $this->where($key, $id)->first();
  }

  public function count(): int {
    [$sql, $binds] = $this->compileSelect('COUNT(*)');
    return (int) $this->db->run($sql, $binds)->fetchColumn();
  }

  public function exists(): bool {
    return $this->count() > 0;
  }

  public function value(string $col): mixed {
    $row = $this->select($col)->first();
    return $row[$col] ?? null;
  }

  public function pluck(string $col): array {
    return array_column($this->select($col)->get(), $col);
  }

  public function sum(string $col): float { return (float) $this->aggregate('SUM', $col); }
  public function avg(string $col): float { return (float) $this->aggregate('AVG', $col); }
  public function min(string $col): mixed { return $this->aggregate('MIN', $col); }
  public function max(string $col): mixed { return $this->aggregate('MAX', $col); }

  private function aggregate(string $fn, string $col): mixed {
    [$sql, $binds] = $this->compileSelect("{$fn}(" . self::col($col) . ') AS agg');
    return $this->db->run($sql, $binds)->fetchColumn();
  }

  public function paginate(int $page = 1, int $perPage = 50): array {
    $page    = max(1, $page);
    $perPage = max(1, $perPage);
    $total   = $this->count();
    $rows    = $this->limit($perPage)->offset(($page - 1) * $perPage)->get();

    return [
      'data'         => $rows,
      'total'        => $total,
      'per_page'     => $perPage,
      'current_page' => $page,
      'last_page'    => (int) max(1, ceil($total / $perPage)),
    ];
  }

  public function chunk(int $size, callable $cb, string $key = 'id'): void {
    $base = $this->orders ? $this : $this->orderBy($key);
    $page = 1;
    do {
      $rows = $base->limit($size)->offset(($page - 1) * $size)->get();
      if (!$rows) {
        return;
      }
      if ($cb($rows) === false) {
        return;
      }
      $page++;
    } while (count($rows) === $size);
  }

  public function insert(array $data, bool $ignoreDuplicates = false): string {
    $rows = array_is_list($data) ? $data : [$data];
    $cols = array_keys($rows[0]);

    $placeholders = '(' . implode(', ', array_fill(0, count($cols), '?')) . ')';
    $allPlaceholders = implode(', ', array_fill(0, count($rows), $placeholders));

    $binds = [];
    foreach ($rows as $row) {
      foreach ($cols as $c) {
        $binds[] = $row[$c] ?? null;
      }
    }

    $colList = implode(', ', array_map([self::class, 'col'], $cols));
    $verb = $ignoreDuplicates ? 'INSERT IGNORE' : 'INSERT';
    $sql = "{$verb} INTO {$this->tableSql()} ({$colList}) VALUES {$allPlaceholders}";
    $this->db->run($sql, $binds);
    return $this->db->lastInsertId();
  }

  public function insertIgnore(array $data): string {
    return $this->insert($data, true);
  }

  public function update(array $data): int {
    if (!$data) {
      return 0;
    }
    $sets = [];
    $binds = [];
    foreach ($data as $col => $val) {
      $sets[] = self::col($col) . ' = ?';
      $binds[] = $val;
    }
    [$whereSql, $whereBinds] = $this->compileWheres();
    $sql = "UPDATE {$this->tableSql()} SET " . implode(', ', $sets) . $whereSql;
    return $this->db->run($sql, array_merge($binds, $whereBinds))->rowCount();
  }

  public function delete(): int {
    [$whereSql, $whereBinds] = $this->compileWheres();
    $sql = "DELETE FROM {$this->tableSql()}{$whereSql}";

    if ($this->limit !== null) {
      if ($this->orders) {
        $sql .= ' ORDER BY ' . implode(', ', $this->orders);
      }
      $sql .= ' LIMIT ' . $this->limit;
    }

    return $this->db->run($sql, $whereBinds)->rowCount();
  }

  public function increment(string $col, int|float $amount = 1, array $extra = []): int {
    return $this->stepColumn($col, $amount, $extra);
  }

  public function decrement(string $col, int|float $amount = 1, array $extra = []): int {
    return $this->stepColumn($col, -$amount, $extra);
  }

  private function stepColumn(string $col, int|float $amount, array $extra): int {
    $sign  = $amount < 0 ? '-' : '+';
    $sets  = [self::col($col) . ' = ' . self::col($col) . " {$sign} ?"];
    $binds = [abs($amount)];
    foreach ($extra as $c => $v) {
      $sets[]  = self::col($c) . ' = ?';
      $binds[] = $v;
    }
    [$whereSql, $whereBinds] = $this->compileWheres();
    $sql = "UPDATE {$this->tableSql()} SET " . implode(', ', $sets) . $whereSql;
    return $this->db->run($sql, array_merge($binds, $whereBinds))->rowCount();
  }

  public function toSql(): string {
    return $this->compileSelect()[0];
  }

  public function toRawSql(): string {
    [$sql, $binds] = $this->compileSelect();
    return self::interpolate($sql, $binds);
  }

  private static function interpolate(string $sql, array $binds): string {
    foreach ($binds as $val) {
      $repr = match (true) {
        $val === null                   => 'NULL',
        is_bool($val)                   => $val ? '1' : '0',
        is_int($val), is_float($val)    => (string) $val,
        is_array($val), is_object($val) => "'" . addslashes(json_encode($val, JSON_UNESCAPED_UNICODE)) . "'",
        default                         => "'" . addslashes((string) $val) . "'",
      };
      if (($pos = strpos($sql, '?')) !== false) {
        $sql = substr($sql, 0, $pos) . $repr . substr($sql, $pos + 1);
      }
    }
    return $sql;
  }

  private function compileSelect(?string $override = null): array {
    $binds = [];
    if ($override !== null) {
      $cols = $override;
    } else {
      $parts = array_map([self::class, 'col'], $this->columns);
      foreach ($this->rawSelects as $r) {
        $parts[] = $r['sql'];
        $binds   = array_merge($binds, $r['binds']);
      }
      $cols = $parts ? implode(', ', $parts) : '*';
    }
    $distinct = $this->distinct && $override === null ? 'DISTINCT ' : '';
    $sql  = "SELECT {$distinct}{$cols} FROM {$this->tableSql()}";

    foreach ($this->joins as $j) {
      $sql  .= ' ' . $j['sql'];
      $binds = array_merge($binds, $j['binds']);
    }

    [$whereSql, $whereBinds] = $this->compileWheres();
    $sql  .= $whereSql;
    $binds = array_merge($binds, $whereBinds);

    if ($this->groups) {
      $sql .= ' GROUP BY ' . implode(', ', $this->groups);
    }

    [$havingSql, $havingBinds] = $this->compileHavings();
    $sql  .= $havingSql;
    $binds = array_merge($binds, $havingBinds);

    if ($this->orders) {
      $sql .= ' ORDER BY ' . implode(', ', $this->orders);
    }
    if ($this->limit !== null) {
      $sql .= ' LIMIT ' . $this->limit;
    }
    if ($this->offset !== null) {
      $sql .= ' OFFSET ' . $this->offset;
    }

    return [$sql, $binds];
  }

  private function compileHavings(): array {
    if (!$this->havings) {
      return ['', []];
    }
    $sql = '';
    $binds = [];
    foreach ($this->havings as $i => $h) {
      $sql .= $i === 0 ? ' HAVING ' : " {$h['bool']} ";
      $sql .= $h['sql'];
      $binds = array_merge($binds, $h['binds']);
    }
    return [$sql, $binds];
  }

  private function compileWheres(): array {
    [$body, $binds] = self::compileConditions($this->wheres);
    return $body === '' ? ['', []] : [' WHERE ' . $body, $binds];
  }

  private static function compileConditions(array $conds): array {
    $sql = '';
    $binds = [];
    foreach ($conds as $i => $w) {
      $sql .= $i === 0 ? '' : " {$w['bool']} ";
      $sql .= $w['sql'];
      $binds = array_merge($binds, $w['binds']);
    }
    return [$sql, $binds];
  }

  private function tableSql(): string {
    return self::col($this->table);
  }

  public function tableColumns(): array {
    return self::$columnCache[$this->table] ??= array_column(
      $this->db->run("SHOW COLUMNS FROM {$this->tableSql()}")->fetchAll(),
      'Field'
    );
  }

  private static function col(string $name): string {
    $name = trim($name);
    if ($name === '*' || str_contains($name, '(')) {
      return $name;
    }
    return implode('.', array_map(
      fn($p) => $p === '*' ? '*' : '`' . str_replace('`', '', $p) . '`',
      explode('.', $name)
    ));
  }
}

