<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}sessions
  DROP KEY idx_visitor_started,
  ADD KEY idx_visitor_started (visitor_id, started_at, flag)";
