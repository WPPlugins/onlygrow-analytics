<?php
defined('ABSPATH') || exit;

return array_map(static function (string $marker): string {
  $pre  = "SUBSTRING_INDEX(url, '{$marker}', 1)";
  $rest = "SUBSTRING(url, CHAR_LENGTH({$pre}) + 1)";
  $tail = "IF(LOCATE('&', {$rest}) > 0, SUBSTRING({$rest}, LOCATE('&', {$rest}) + 1), '')";
  $like = str_replace('_', '\\\\_', $marker);
  return "UPDATE {prefix}resources SET url = TRIM(TRAILING '?' FROM TRIM(TRAILING '&' FROM CONCAT({$pre}, {$tail})))
    WHERE url LIKE '%?{$like}%' OR url LIKE '%&{$like}%'";
}, ['key=wc_order_', 'payment_key=']);
