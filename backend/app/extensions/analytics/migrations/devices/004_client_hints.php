<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}devices
  ADD COLUMN model    VARCHAR(64) NULL COMMENT 'Modelo de los Client Hints (SM-S918B, Pixel 8)' AFTER brand,
  ADD COLUMN hints_hi VARCHAR(160) NULL COMMENT 'Client Hints de alta entropia: modelo|version del SO|formFactors' AFTER hints";
