<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}daily_devices
  ADD COLUMN views    INT UNSIGNED    NOT NULL DEFAULT 0 COMMENT 'Paginas vistas de esas sesiones' AFTER visits,
  ADD COLUMN bounces  INT UNSIGNED    NOT NULL DEFAULT 0 AFTER views,
  ADD COLUMN duration BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Suma de segundos de esas sesiones' AFTER bounces";
