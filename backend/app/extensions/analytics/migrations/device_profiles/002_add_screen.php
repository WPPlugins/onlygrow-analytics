<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}device_profiles
  ADD COLUMN screen_width  SMALLINT UNSIGNED NULL COMMENT 'screen.width (px CSS)' AFTER avail_height,
  ADD COLUMN screen_height SMALLINT UNSIGNED NULL COMMENT 'screen.height (px CSS)' AFTER screen_width,
  ADD COLUMN pixel_ratio   DECIMAL(4,2)      NULL COMMENT 'devicePixelRatio' AFTER screen_height";
