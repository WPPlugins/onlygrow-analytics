<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

final class StrHelper {

  public function normalize(?string $text): string {
    if ($text === null || $text === '') {
      return '';
    }
    $text = mb_strtolower($text, 'UTF-8');
    return strtr($text, [
      'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
      'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u',
      'â' => 'a', 'ê' => 'e', 'î' => 'i', 'ô' => 'o', 'û' => 'u',
      'ä' => 'a', 'ë' => 'e', 'ï' => 'i', 'ö' => 'o', 'ü' => 'u',
      'ã' => 'a', 'õ' => 'o', 'ç' => 'c', 'ñ' => 'n',
    ]);
  }

  public function containsAllWords(?string $needle, ?string $haystack): bool {
    if ($needle === null || $needle === '' || $haystack === null || $haystack === '') {
      return false;
    }
    $hay   = $this->normalize($haystack);
    $words = preg_split('/\s+/', $this->normalize($needle), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    foreach ($words as $word) {
      if (!str_contains($hay, $word)) {
        return false;
      }
    }
    return $words !== [];
  }

  public function isJson(?string $string): bool {
    if ($string === null || $string === '') {
      return false;
    }
    json_decode($string);
    return json_last_error() === JSON_ERROR_NONE;
  }

  public function json(?string $text): ?array {
    $t = trim((string) $text);
    if ($t === '') {
      return null;
    }

    $tries = [$t];

    if (preg_match('/```[a-z]*\s*(.+?)\s*```/is', $t, $m)) {
      $tries[] = trim($m[1]);
    }

    $start = min(array_filter([strpos($t, '{'), strpos($t, '[')], fn ($p) => $p !== false) ?: [-1]);
    $end   = max([strrpos($t, '}'), strrpos($t, ']')]);
    if ($start >= 0 && $end > $start) {
      $tries[] = substr($t, $start, $end - $start + 1);
    }

    foreach ($tries as $try) {
      $decoded = json_decode($try, true);
      if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        return $decoded;
      }
    }
    return null;
  }

  public function toCamelCase(?string $string): string {
    if ($string === null || $string === '') {
      return '';
    }
    $string = str_replace(['-', '_'], ' ', $string);
    $string = str_replace(' ', '', ucwords($string));
    return lcfirst($string);
  }

  public function toKebabCase(?string $string): string {
    if ($string === null || $string === '') {
      return '';
    }
    $string = preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $string);
    return strtolower(str_replace('_', '-', $string));
  }

  public function slug(?string $text): string {
    $text = $this->normalize($text);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
  }

  public function truncate(?string $text, int $length, string $end = '…'): string {
    if ($text === null || $text === '') {
      return '';
    }
    if (mb_strlen($text, 'UTF-8') <= $length) {
      return $text;
    }
    return mb_substr($text, 0, $length, 'UTF-8') . $end;
  }

  public function random(int $length = 32): string {
    $bytes = random_bytes((int) ceil($length / 2));
    return substr(bin2hex($bytes), 0, $length);
  }
}

