<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class ValidationHelper implements OgAware {
  use OgAwareTrait;

  public function email(?string $email): bool {
    return $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
  }

  public function url(?string $url): bool {
    return $url !== null && filter_var($url, FILTER_VALIDATE_URL) !== false;
  }

  public function phone(?string $phone): bool {
    return $phone !== null && $phone !== '' && preg_match('/^[\+\-\d\s\(\)]+$/', $phone) === 1;
  }

  public function numeric($val): bool {
    return is_numeric($val);
  }

  public function range($val, $min, $max): bool {
    return is_numeric($val) && $val >= $min && $val <= $max;
  }

  public function minLength(?string $value, int $min): bool {
    return $value !== null && mb_strlen($value) >= $min;
  }

  public function maxLength(?string $value, int $max): bool {
    return $value !== null && mb_strlen($value) <= $max;
  }

  public function length(?string $value, int $min, int $max): bool {
    if ($value === null) {
      return false;
    }
    $len = mb_strlen($value);
    return $len >= $min && $len <= $max;
  }

  public function in(mixed $value, array $allowed, bool $strict = true): bool {
    return in_array($value, $allowed, $strict);
  }

  public function regex(?string $value, string $pattern): bool {
    return $value !== null && @preg_match($pattern, $value) === 1;
  }

  public function date(?string $value, ?string $format = null): bool {
    if ($value === null || $value === '') {
      return false;
    }
    if ($format !== null) {
      $d = \DateTime::createFromFormat($format, $value);
      return $d !== false && $d->format($format) === $value;
    }
    $p = date_parse($value);
    return $p['error_count'] === 0
      && $p['warning_count'] === 0
      && !isset($p['relative'])
      && is_int($p['year']) && is_int($p['month']) && is_int($p['day']);
  }

  public function integer(mixed $value): bool {
    return filter_var($value, FILTER_VALIDATE_INT) !== false;
  }

  public function boolean(mixed $value): bool {
    return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) !== null;
  }

  public function json(?string $value): bool {
    return $this->og->str->isJson($value);
  }

  public function required(array $data, array $fields): array {
    $errors = [];
    foreach ($fields as $field) {
      $v = $data[$field] ?? null;
      $empty = $v === null || $v === '' || (is_string($v) && trim($v) === '') || $v === [];
      if ($empty) {
        $errors[] = $this->og->lang->get('validation.required', ['field' => $field]);
      }
    }
    return ['valid' => $errors === [], 'errors' => $errors];
  }

  public function unique(string $field, string $table, mixed $value, ?int $exceptId = null, string $key = 'id', ?string $scope = null): bool {
    $q = $this->og->db->table($table, $scope)->where($field, $value);
    if ($exceptId !== null) {
      $q = $q->where($key, '!=', $exceptId);
    }
    return !$q->exists();
  }

  public function exists(string $field, string $table, mixed $value, ?string $scope = null): bool {
    return $this->og->db->table($table, $scope)->where($field, $value)->exists();
  }

  public function sanitizeText(?string $text): string {
    if ($text === null) {
      return '';
    }
    return htmlspecialchars(wp_strip_all_tags($text), ENT_QUOTES, 'UTF-8');
  }

  public function sanitizeEmail(?string $email): string {
    if ($email === null) {
      return '';
    }
    return filter_var(trim($email), FILTER_SANITIZE_EMAIL) ?: '';
  }
}

