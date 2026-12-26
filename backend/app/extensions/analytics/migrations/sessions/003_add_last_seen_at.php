<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}sessions
  ADD COLUMN last_seen_at DATETIME NULL COMMENT 'Ultima actividad: vista, heartbeat o evento (UTC)' AFTER ended_at,
  ADD KEY idx_last_seen (last_seen_at)";
