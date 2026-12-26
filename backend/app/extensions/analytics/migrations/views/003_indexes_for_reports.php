<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}views
  DROP KEY idx_visitor,
  DROP KEY idx_page_status,
  DROP KEY idx_resource_viewed,
  DROP KEY idx_viewed_at,
  ADD KEY idx_resource_viewed_visitor (resource_id, viewed_at, visitor_id),
  ADD KEY idx_viewed_visitor (viewed_at, visitor_id)";
