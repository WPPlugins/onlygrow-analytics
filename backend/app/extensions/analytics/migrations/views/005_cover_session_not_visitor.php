<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}views
  DROP KEY idx_viewed_resource_visitor,
  DROP KEY idx_resource_viewed_visitor,
  ADD KEY idx_viewed_resource_session (viewed_at, resource_id, session_id),
  ADD KEY idx_resource_viewed_session (resource_id, viewed_at, session_id)";
