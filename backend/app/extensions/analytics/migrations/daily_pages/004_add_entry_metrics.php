<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}daily_pages
  ADD COLUMN entry_views    INT UNSIGNED    NOT NULL DEFAULT 0 COMMENT 'Paginas vistas de las sesiones que entraron por esta' AFTER bounces,
  ADD COLUMN entry_duration BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Segundos de las sesiones que entraron por esta' AFTER entry_views";
