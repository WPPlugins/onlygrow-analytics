<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}sessions
  ADD COLUMN flag TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 persona · 1 spam de referrers · 2 bot' AFTER is_bounce,
  DROP KEY idx_started_cover,
  ADD KEY idx_started_cover (started_at, visitor_id, is_bounce, duration, geo_id, device_id, landing_resource_id, flag)";
