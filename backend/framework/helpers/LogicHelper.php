<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use Exception;
use OgAware;
use OgAwareTrait;

final class LogicHelper implements OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework', 'module' => 'logic'];

  private array $customOps = [];

  public function addOp(string $name, callable $callable): void {
    $this->customOps[$name] = $callable;
  }

  public function apply($logic = [], $data = []) {
    if (is_object($logic)) {
      $logic = (array) $logic;
    }

    if (!$this->isLogic($logic)) {
      if (is_array($logic)) {
        return array_map(fn($item) => $this->apply($item, $data), $logic);
      }
      return $logic;
    }

    $op     = $this->operator($logic);
    $values = $this->values($logic);

    $lazy = $this->applyLazy($op, $values, $data);
    if ($lazy !== self::NOT_LAZY) {
      return $lazy;
    }

    $operation = $this->customOps[$op] ?? ($this->ops($data)[$op] ?? null);
    if ($operation === null) {
      throw new Exception("Operador no reconocido: {$op}"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }

    $values = array_map(fn($value) => $this->apply($value, $data), $values);

    return call_user_func_array($operation, $values);
  }

  public function evaluate($logic = [], $data = []): array {
    if (is_object($logic)) {
      $logic = (array) $logic;
    }

    if (!$this->isLogic($logic)) {
      $result = $this->apply($logic, $data);
      return [
        'result'        => $this->truthy($result),
        'details'       => ['value' => $result],
        'matched_rules' => [],
      ];
    }

    $op     = $this->operator($logic);
    $values = $this->values($logic);

    if ($op === 'and') return $this->evaluateAnd($values, $data);
    if ($op === 'or')  return $this->evaluateOr($values, $data);

    $result = $this->apply($logic, $data);
    return [
      'result'        => $this->truthy($result),
      'details'       => ['operator' => $op, 'value' => $result],
      'matched_rules' => [],
    ];
  }

  public function usesData($logic): array {
    if (is_object($logic)) {
      $logic = (array) $logic;
    }
    $collection = [];

    if ($this->isLogic($logic)) {
      $op     = $this->operator($logic);
      $values = (array) $logic[$op];

      if ($op === 'var') {
        $collection[] = $values[0] ?? null;
      } else {
        foreach ($values as $value) {
          $collection = array_merge($collection, $this->usesData($value));
        }
      }
    }

    return array_values(array_unique(array_filter($collection, fn($v) => $v !== null)));
  }

  private const NOT_LAZY = "\0not-lazy\0";

  private function isLogic($array): bool {
    return is_array($array)
      && count($array) === 1
      && is_string($this->operator($array));
  }

  private function operator(array $logic) {
    return array_keys($logic)[0];
  }

  private function values(array $logic, bool $fixUnary = true): array {
    $op     = $this->operator($logic);
    $values = $logic[$op];

    if ($fixUnary && (!is_array($values) || $this->isLogic($values))) {
      $values = [$values];
    }
    return $values;
  }

  private function truthy($logic): bool {
    if ($logic === "0") return true;
    return (bool) $logic;
  }

  private function applyLazy(string $op, array $values, $data) {
    switch ($op) {
      case 'if':
      case '?:':
        $i = 0;
        for ($i = 0; $i < count($values) - 1; $i += 2) {
          if ($this->truthy($this->apply($values[$i], $data))) {
            return $this->apply($values[$i + 1], $data);
          }
        }
        if (count($values) === $i + 1) {
          return $this->apply($values[$i], $data);
        }
        return null;

      case 'and':
        $current = null;
        foreach ($values as $value) {
          $current = $this->apply($value, $data);
          if (!$this->truthy($current)) {
            return $current;
          }
        }
        return $current;

      case 'or':
        $current = null;
        foreach ($values as $value) {
          $current = $this->apply($value, $data);
          if ($this->truthy($current)) {
            return $current;
          }
        }
        return $current;

      case 'filter':
        $scoped = $this->apply($values[0] ?? null, $data);
        if (!$scoped || !is_array($scoped)) return [];
        $inner = $values[1] ?? null;
        return array_values(array_filter(
          $scoped,
          fn($datum) => $this->truthy($this->apply($inner, $datum))
        ));

      case 'map':
        $scoped = $this->apply($values[0] ?? null, $data);
        if (!$scoped || !is_array($scoped)) return [];
        $inner = $values[1] ?? null;
        return array_map(fn($datum) => $this->apply($inner, $datum), $scoped);

      case 'reduce':
        $scoped  = $this->apply($values[0] ?? null, $data);
        $inner   = $values[1] ?? null;
        $initial = isset($values[2]) ? $this->apply($values[2], $data) : null;
        if (!$scoped || !is_array($scoped)) return $initial;
        return array_reduce(
          $scoped,
          fn($acc, $curr) => $this->apply($inner, ['current' => $curr, 'accumulator' => $acc]),
          $initial
        );

      case 'all':
        $scoped = $this->apply($values[0] ?? null, $data);
        if (!$scoped || !is_array($scoped)) return false;
        $inner    = $values[1] ?? null;
        $filtered = array_filter($scoped, fn($datum) => $this->truthy($this->apply($inner, $datum)));
        return count($filtered) === count($scoped);

      case 'none':
        return count($this->apply(['filter' => $values], $data)) === 0;

      case 'some':
        return count($this->apply(['filter' => $values], $data)) > 0;
    }

    return self::NOT_LAZY;
  }

  private function ops($data): array {
    return [
      '=='        => fn($a, $b) => $a == $b,
      '='         => fn($a, $b) => $a == $b,
      '==='       => fn($a, $b) => $a === $b,
      '!='        => fn($a, $b) => $a != $b,
      '!=='       => fn($a, $b) => $a !== $b,
      'equal'     => fn($a, $b) => $a == $b,
      'eq'        => fn($a, $b) => $a == $b,
      'not_equal' => fn($a, $b) => $a != $b,
      'neq'       => fn($a, $b) => $a != $b,
      '>'         => fn($a, $b) => $a > $b,
      '>='        => fn($a, $b) => $a >= $b,

      '<'  => function ($a, $b, $c = null) {
        if ($c === null) return $a < $b;
        return ($a < $b) && ($b < $c);
      },
      '<=' => function ($a, $b, $c = null) {
        if ($c === null) return $a <= $b;
        return ($a <= $b) && ($b <= $c);
      },

      '!!' => fn($a) => $this->truthy($a),
      '!'  => fn($a) => !$this->truthy($a),

      'log' => function ($a) {
        $this->og->log->info('logic: ' . json_encode($a, JSON_UNESCAPED_UNICODE), [], self::LOG);
        return $a;
      },

      'var' => function ($a = null, $default = null) use ($data) {
        if ($a === null || $a === "") return $data;

        foreach (explode('.', (string) $a) as $prop) {
          if ((is_array($data) || $data instanceof \ArrayAccess) && isset($data[$prop])) {
            $data = $data[$prop];
          } elseif (is_object($data) && isset($data->{$prop})) {
            $data = $data->{$prop};
          } else {
            return $default;
          }
        }
        return $data;
      },

      'missing' => function () use ($data) {
        $values = func_get_args();
        if (!$this->isLogic($values) && isset($values[0]) && is_array($values[0])) {
          $values = $values[0];
        }

        $missing = [];
        foreach ($values as $dataKey) {
          $value = $this->apply(['var' => $dataKey], $data);
          if ($value === null || $value === "") {
            $missing[] = $dataKey;
          }
        }
        return $missing;
      },

      'missing_some' => function ($min, $opts) use ($data) {
        $areMissing = $this->apply(['missing' => $opts], $data);
        if (count($opts) - count($areMissing) >= $min) {
          return [];
        }
        return $areMissing;
      },

      'in' => function ($a, $b) {
        if (is_array($b))  return in_array($a, $b);
        if (is_string($b)) return $a !== '' && str_contains($b, (string) $a);
        return false;
      },

      'cat'    => fn(...$args) => implode('', $args),
      'max'    => fn(...$args) => max($args),
      'min'    => fn(...$args) => min($args),
      '+'      => fn(...$args) => array_sum($args),
      '-'      => fn($a, $b = null) => $b === null ? -$a : $a - $b,
      '*'      => fn(...$args) => array_reduce($args, fn($a, $b) => $a * $b, 1),
      '%'      => fn($a, $b) => $b == 0 ? null : $a % $b,
      '/'      => fn($a, $b) => $b == 0 ? null : $a / $b,
      'merge'  => fn(...$args) => array_reduce($args, fn($a, $b) => array_merge((array) $a, (array) $b), []),
      'substr' => fn(...$args) => substr(...$args),
    ];
  }

  private function evaluateAnd(array $conditions, $data): array {
    $details      = [];
    $allMet       = true;
    $matchedRules = [];

    foreach ($conditions as $index => $condition) {
      $eval = $this->evaluate($condition, $data);

      $details[] = [
        'index'     => $index,
        'condition' => $condition,
        'result'    => $eval['result'],
        'details'   => $eval['details'],
      ];

      if (!$eval['result']) {
        $allMet = false;
      }
    }

    if ($allMet && count($details) > 0) {
      $matchedRules[] = ['operator' => 'and', 'conditions' => $details];
    }

    return ['result' => $allMet, 'details' => $details, 'matched_rules' => $matchedRules];
  }

  private function evaluateOr(array $conditions, $data): array {
    $details      = [];
    $anyMet       = false;
    $matchedRules = [];

    foreach ($conditions as $index => $condition) {
      $eval = $this->evaluate($condition, $data);

      $details[] = [
        'index'     => $index,
        'condition' => $condition,
        'result'    => $eval['result'],
        'details'   => $eval['details'],
      ];

      if ($eval['result']) {
        $anyMet         = true;
        $matchedRules[] = [
          'index'     => $index,
          'operator'  => 'or',
          'condition' => $condition,
          'details'   => $eval['details'],
        ];
      }
    }

    return ['result' => $anyMet, 'details' => $details, 'matched_rules' => $matchedRules];
  }
}

