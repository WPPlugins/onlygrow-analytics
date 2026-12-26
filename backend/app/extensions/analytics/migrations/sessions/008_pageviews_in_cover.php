<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}sessions
  DROP KEY idx_started_cover,
  ADD KEY idx_started_cover (started_at, visitor_id, is_bounce, duration, geo_id, device_id, landing_resource_id, flag, pageviews)";
