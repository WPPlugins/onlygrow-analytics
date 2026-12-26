<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}views
  DROP KEY idx_viewed_resource_session,
  ADD KEY idx_viewed_resource_session (viewed_at, resource_id, session_id, page_status)";
