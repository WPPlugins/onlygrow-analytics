<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}views
  ADD COLUMN view_token CHAR(36) NULL COMMENT 'uuid de la vista (lo genera el tracker); los heartbeats lo traen' AFTER session_id,
  ADD KEY idx_view_token (view_token)";
