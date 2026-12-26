<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use InvalidArgumentException;

final class CronHelper {

  private const RANGES = [
    [0, 59],
    [0, 23],
    [1, 31],
    [1, 12],
    [0, 6],
  ];

  public function next(string $expr, ?int $from = null): ?int {
    try {
      $sets = $this->parse($expr);
    } catch (InvalidArgumentException) {
      return null;
    }

    $from = $from ?? time();
    $ts  = ((int) floor($from / 60) + 1) * 60;
    $cap = $ts + 366 * 24 * 60 * 60;

    for (; $ts <= $cap; $ts += 60) {
      if ($this->matchesSets($sets, $ts)) {
        return $ts;
      }
    }
    return null;
  }

  public function matches(string $expr, int $ts): bool {
    try {
      return $this->matchesSets($this->parse($expr), $ts);
    } catch (InvalidArgumentException) {
      return false;
    }
  }

  public function isValid(string $expr): bool {
    try {
      $this->parse($expr);
      return true;
    } catch (InvalidArgumentException) {
      return false;
    }
  }

  private function parse(string $expr): array {
    $fields = preg_split('/\s+/', trim($expr)) ?: [];
    if (count($fields) !== 5) {
      throw new InvalidArgumentException("Cron inválido (se esperan 5 campos): '{$expr}'"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }

    $sets = [];
    foreach (self::RANGES as $i => [$min, $max]) {
      $sets[$i] = $this->parseField($fields[$i], $min, $max, $i === 4);
    }
    $sets['dom_star'] = trim($fields[2]) === '*';
    $sets['dow_star'] = trim($fields[4]) === '*';
    return $sets;
  }

  private function parseField(string $field, int $min, int $max, bool $isDow): array {
    $allowed = [];
    foreach (explode(',', trim($field)) as $part) {
      $part = trim($part);
      if ($part === '') {
        throw new InvalidArgumentException("Campo cron vacío");
      }

      $step  = 1;
      $range = $part;
      if (str_contains($part, '/')) {
        [$range, $stepRaw] = explode('/', $part, 2);
        if (!ctype_digit($stepRaw) || (int) $stepRaw < 1) {
          throw new InvalidArgumentException("Paso cron inválido: '{$part}'"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
        }
        $step = (int) $stepRaw;
      }

      if ($range === '*') {
        $lo = $min;
        $hi = $max;
      } elseif (str_contains($range, '-')) {
        [$loRaw, $hiRaw] = explode('-', $range, 2);
        $lo = $this->intField($loRaw, $isDow);
        $hi = $this->intField($hiRaw, $isDow);
      } else {
        $lo = $hi = $this->intField($range, $isDow);
      }

      if ($lo < $min || $hi > $max || $lo > $hi) {
        throw new InvalidArgumentException("Valor cron fuera de rango: '{$part}' (permitido {$min}-{$max})"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
      }
      for ($v = $lo; $v <= $hi; $v += $step) {
        $allowed[$v] = true;
      }
    }
    return $allowed;
  }

  private function intField(string $raw, bool $isDow): int {
    $raw = trim($raw);
    if (!ctype_digit($raw)) {
      throw new InvalidArgumentException("Valor cron no numérico: '{$raw}'"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }
    $n = (int) $raw;
    if ($isDow && $n === 7) {
      return 0;
    }
    return $n;
  }

  private function matchesSets(array $sets, int $ts): bool {
    $min = (int) gmdate('i', $ts);
    $hr  = (int) gmdate('G', $ts);
    $dom = (int) gmdate('j', $ts);
    $mon = (int) gmdate('n', $ts);
    $dow = (int) gmdate('w', $ts);

    if (!isset($sets[0][$min]) || !isset($sets[1][$hr]) || !isset($sets[3][$mon])) {
      return false;
    }

    $domHit = isset($sets[2][$dom]);
    $dowHit = isset($sets[4][$dow]);

    if (!$sets['dom_star'] && !$sets['dow_star']) {
      return $domHit || $dowHit;
    }
    return $domHit && $dowHit;
  }
}

