<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}views
  DROP KEY idx_viewed_visitor,
  ADD KEY idx_viewed_resource_visitor (viewed_at, resource_id, visitor_id)";
