<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}daily_geo
  ADD COLUMN device_type VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'devices.device_type (Unknown si falta)' AFTER city,
  ADD COLUMN views    INT UNSIGNED    NOT NULL DEFAULT 0 COMMENT 'Paginas vistas de esas sesiones' AFTER visits,
  ADD COLUMN bounces  INT UNSIGNED    NOT NULL DEFAULT 0 AFTER views,
  ADD COLUMN duration BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Suma de segundos de esas sesiones' AFTER bounces,
  DROP PRIMARY KEY,
  ADD PRIMARY KEY (date, country_code, region, city, device_type, flag)";
