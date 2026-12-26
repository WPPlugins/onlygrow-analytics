<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}sessions
  DROP KEY idx_visitor,
  DROP KEY idx_referrer,
  DROP KEY idx_device,
  DROP KEY idx_geo_id,
  DROP KEY idx_wp_user,
  DROP KEY idx_utm_source_medium,
  DROP KEY idx_utm_campaign,
  DROP KEY idx_started_at,
  ADD KEY idx_started_cover (started_at, visitor_id, is_bounce, duration, geo_id, device_id, landing_resource_id),
  ADD KEY idx_bounce_close (is_bounce, ended_at)";
