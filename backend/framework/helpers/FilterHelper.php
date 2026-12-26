<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;
use OgQuery;

final class FilterHelper implements OgAware {
  use OgAwareTrait;

  public const OPS = [
    'text'   => ['is', 'not', 'contains', 'not_contains', 'starts'],
    'number' => ['is', 'gt', 'lt', 'between'],
    'range'  => ['between'],
    'flag'   => ['is', 'not'],
  ];
  private const MAX_GROUPS = 20;
  private const MAX_ITEMS  = 50;
  private const MAX_VALUES = 200;
  private const MAX_LEN    = 500;

  public function normalize(mixed $input, ?array $map = null): array {
    if (is_string($input)) {
      $input = json_decode($input, true);
    }
    $groups = [];
    if (is_array($input) && array_is_list($input)) {
      $groups = [['match' => 'and', 'items' => $input]];
    } elseif (is_array($input) && is_array($input['groups'] ?? null)) {
      $groups = $input['groups'];
    }
    $out = ['match' => (($input['match'] ?? 'and') === 'or') ? 'or' : 'and', 'groups' => []];
    foreach (array_slice($groups, 0, self::MAX_GROUPS) as $g) {
      $items = [];
      foreach (array_slice((array) ($g['items'] ?? []), 0, self::MAX_ITEMS) as $c) {
        if (($clean = $this->clean($c, $map)) !== null) {
          $items[] = $clean;
        }
      }
      if ($items) {
        $out['groups'][] = ['match' => (($g['match'] ?? 'and') === 'or') ? 'or' : 'and', 'items' => $items];
      }
    }
    return $out;
  }

  public function sql(mixed $input, array $map): array {
    $tree  = $this->normalize($input, $map);
    $binds = [];
    $parts = [];
    $count = 0;
    foreach ($tree['groups'] as $g) {
      $conds = [];
      foreach ($g['items'] as $c) {
        if (($s = $this->condSql($c, $map[$c['id']], $binds)) !== null) {
          $conds[] = $s;
          $count++;
        }
      }
      if ($conds) {
        $parts[] = '(' . implode($g['match'] === 'or' ? ' OR ' : ' AND ', $conds) . ')';
      }
    }
    $sql = $parts ? '(' . implode($tree['match'] === 'or' ? ' OR ' : ' AND ', $parts) . ')' : '';
    return ['sql' => $sql, 'binds' => $binds, 'and' => $sql === '' ? '' : ' AND ' . $sql, 'count' => $count];
  }

  public function inline(mixed $input, array $map): string {
    $f = $this->sql($input, $map);
    if ($f['sql'] === '') {
      return '';
    }
    $binds = $f['binds'];
    $coll = $this->collation();
    return (string) preg_replace_callback('/\?/', static function () use (&$binds, $coll) {
      $v = array_shift($binds);
      if (is_int($v) || is_float($v)) {
        return (string) $v;
      }
      if (is_bool($v)) {
        return $v ? '1' : '0';
      }
      $v = (string) $v;
      return $v === '' ? "''" : "_utf8mb4 X'" . bin2hex($v) . "'" . ($coll !== '' ? ' COLLATE ' . $coll : '');
    }, $f['sql']);
  }

  private ?string $coll = null;

  private function collation(): string {
    if ($this->coll === null) {
      $c = '';
      try {
        $c = (string) ($this->og->db->raw('SELECT @@collation_connection AS c')[0]['c'] ?? '');
      } catch (\Throwable $e) {  }
      $this->coll = preg_match('/^utf8mb4_[a-z0-9_]+$/', $c) ? $c : '';
    }
    return $this->coll;
  }

  public function apply(OgQuery $query, mixed $input, array $map): OgQuery {
    $f = $this->sql($input, $map);
    return $f['sql'] === '' ? $query : $query->whereRaw($f['sql'], $f['binds']);
  }

  public function logic(mixed $input, ?array $map = null): array {
    $tree = $this->normalize($input, $map);
    $all  = [];
    foreach ($tree['groups'] as $g) {
      $conds = array_map(fn (array $c) => $this->condLogic($c, $map[$c['id']] ?? []), $g['items']);
      $all[] = count($conds) === 1 ? $conds[0] : [$g['match'] => $conds];
    }
    if (!$all) {
      return ['!!' => [true]];
    }
    return count($all) === 1 ? $all[0] : [$tree['match'] => $all];
  }

  public function matches(mixed $input, array $data, ?array $map = null): bool {
    return (bool) $this->og->logic->apply($this->logic($input, $map), $data);
  }

  private function type(array $def): string {
    return (string) ($def['type'] ?? (isset($def['sql']) ? 'flag' : 'text'));
  }

  private function clean(mixed $c, ?array $map): ?array {
    if (!is_array($c) || !is_string($c['id'] ?? null) || $c['id'] === '') {
      return null;
    }
    $id  = $c['id'];
    $def = $map === null ? [] : ($map[$id] ?? null);
    if ($def === null) {
      return null;
    }
    $type = $this->type($def);
    $ops  = (array) ($def['ops'] ?? self::OPS[$type] ?? self::OPS['text']);
    $op   = is_string($c['op'] ?? null) && $c['op'] !== '' ? $c['op'] : $ops[0];
    if (!in_array($op, $ops, true)) {
      return null;
    }
    if ($type === 'flag') {
      return ['id' => $id, 'op' => $op, 'value' => [true]];
    }
    if (isset($def['apply'])) {
      $raw = $c['value'] ?? true;
      if (is_array($raw) && count($raw) === 1 && is_array($raw[0] ?? null) && !array_is_list($raw[0])) {
        $raw = $raw[0];
      }
      if (is_array($raw) && !array_is_list($raw)) {
        $obj = [];
        foreach (array_slice($raw, 0, 20, true) as $k => $x) {
          if (is_string($k) && ($s = $this->scalars($x, true))) {
            $obj[mb_substr($k, 0, 64)] = $s[0];
          }
        }
        return $obj ? ['id' => $id, 'op' => $op, 'value' => [$obj]] : null;
      }
      $vals = $this->scalars($raw, true);
      return $vals ? ['id' => $id, 'op' => $op, 'value' => $vals] : null;
    }
    $raw = $c['value'] ?? null;
    if ($type === 'range' || $op === 'between') {
      [$from, $to] = is_array($raw) && array_is_list($raw) ? [$raw[0] ?? null, $raw[1] ?? null] : [$raw['from'] ?? null, $raw['to'] ?? null];
      $from = is_numeric($from) ? $from + 0 : null;
      $to   = is_numeric($to) ? $to + 0 : null;
      return $from === null && $to === null ? null : ['id' => $id, 'op' => 'between', 'value' => ['from' => $from, 'to' => $to]];
    }
    $vals = $this->scalars($raw, false);
    if (isset($def['values'])) {
      $vals = array_values(array_map(fn ($v) => $def['values'][$v], array_filter($vals, fn ($v) => array_key_exists($v, $def['values']))));
    }
    if ($type === 'number') {
      $vals = array_values(array_map(fn ($v) => $v + 0, array_filter($vals, 'is_numeric')));
    }
    return $vals ? ['id' => $id, 'op' => $op, 'value' => $vals] : null;
  }

  private function scalars(mixed $v, bool $keepTrue): array {
    $list = is_array($v) ? array_values($v) : [$v];
    $out  = [];
    foreach (array_slice($list, 0, self::MAX_VALUES) as $x) {
      if (is_bool($x)) {
        if ($x && $keepTrue) {
          $out[] = true;
        }
      } elseif (is_int($x) || is_float($x)) {
        $out[] = $x;
      } elseif (is_string($x) && ($x = trim($x)) !== '') {
        $out[] = mb_substr($x, 0, self::MAX_LEN);
      }
    }
    return $out;
  }

  private function condSql(array $c, array $def, array &$binds): ?string {
    if (isset($def['apply']) && is_callable($def['apply'])) {
      $r = ($def['apply'])($c, $this->og);
      if (!is_array($r) || empty($r['sql'])) {
        return null;
      }
      array_push($binds, ...array_values((array) ($r['binds'] ?? [])));
      return '(' . $r['sql'] . ')';
    }
    if ($this->type($def) === 'flag') {
      return $c['op'] === 'not' ? 'NOT (' . $def['sql'] . ')' : '(' . $def['sql'] . ')';
    }
    $col = (string) ($def['col'] ?? '');
    if ($col === '') {
      return null;
    }
    $v  = $c['value'];
    $ph = static fn (array $l) => implode(', ', array_fill(0, count($l), '?'));
    $like = static fn (string $s, string $mode) => ($mode === 'starts' ? '' : '%') . addcslashes($s, '%_\\') . '%';
    switch ($c['op']) {
      case 'is':
        array_push($binds, ...$v);
        return count($v) > 1 ? "{$col} IN ({$ph($v)})" : "{$col} = ?";
      case 'not':
        array_push($binds, ...$v);
        return "({$col} IS NULL OR " . (count($v) > 1 ? "{$col} NOT IN ({$ph($v)})" : "{$col} <> ?") . ')';
      case 'contains':
      case 'starts':
        $or = [];
        foreach ($v as $x) {
          $or[]    = "{$col} LIKE ?";
          $binds[] = $like((string) $x, $c['op']);
        }
        return '(' . implode(' OR ', $or) . ')';
      case 'not_contains':
        $and = [];
        foreach ($v as $x) {
          $and[]   = "{$col} NOT LIKE ?";
          $binds[] = $like((string) $x, 'contains');
        }
        return "({$col} IS NULL OR (" . implode(' AND ', $and) . '))';
      case 'gt':
        $binds[] = $v[0];
        return "{$col} > ?";
      case 'lt':
        $binds[] = $v[0];
        return "{$col} < ?";
      case 'between':
        ['from' => $from, 'to' => $to] = $v;
        if ($from !== null && $to !== null) {
          array_push($binds, min($from, $to), max($from, $to));
          return "{$col} BETWEEN ? AND ?";
        }
        $binds[] = $from ?? $to;
        return $from !== null ? "{$col} >= ?" : "{$col} <= ?";
    }
    return null;
  }

  private function condLogic(array $c, array $def): array {
    $var = ['var' => (string) ($def['var'] ?? $c['id'])];
    $v   = $c['value'];
    if ($this->type($def) === 'flag') {
      return $c['op'] === 'not' ? ['!' => [$var]] : ['!!' => [$var]];
    }
    $is = static fn (array $l) => count($l) > 1 ? ['in' => [$var, $l]] : ['==' => [$var, $l[0]]];
    return match ($c['op']) {
      'is'           => $is($v),
      'not'          => ['!' => [$is($v)]],
      'contains'     => ['or' => array_map(fn ($x) => ['in' => [$x, $var]], $v)],
      'not_contains' => ['!' => [['or' => array_map(fn ($x) => ['in' => [$x, $var]], $v)]]],
      'starts'       => ['or' => array_map(fn ($x) => ['==' => [['substr' => [$var, 0, mb_strlen((string) $x)]], $x]], $v)],
      'gt'           => ['>' => [$var, $v[0]]],
      'lt'           => ['<' => [$var, $v[0]]],
      'between'      => $v['from'] !== null && $v['to'] !== null ? ['<=' => [min($v['from'], $v['to']), $var, max($v['from'], $v['to'])]]
                        : ($v['from'] !== null ? ['>=' => [$var, $v['from']]] : ['<=' => [$var, $v['to']]]),
      default        => ['!!' => [true]],
    };
  }
}

