<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}daily_pages
  ADD COLUMN not_found INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Vistas con page_status 404/410' AFTER bounces";
