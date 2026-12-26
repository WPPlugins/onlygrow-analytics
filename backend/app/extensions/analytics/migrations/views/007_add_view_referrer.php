<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}views
  ADD COLUMN referrer_id INT UNSIGNED NULL COMMENT 'referrers.id si llegó desde otra web' AFTER resource_id,
  ADD COLUMN from_resource_id BIGINT UNSIGNED NULL COMMENT 'resources.id si llegó desde otra página del sitio' AFTER referrer_id";
