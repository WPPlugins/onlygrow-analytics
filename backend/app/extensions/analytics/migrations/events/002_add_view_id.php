<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}events
  ADD COLUMN view_id BIGINT UNSIGNED NULL COMMENT 'views.id (por el view_token del tracker); NULL en eventos viejos' AFTER visitor_id,
  ADD KEY idx_view_id (view_id)";
