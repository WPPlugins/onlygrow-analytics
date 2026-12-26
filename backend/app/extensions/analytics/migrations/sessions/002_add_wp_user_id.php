<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}sessions
  ADD COLUMN wp_user_id BIGINT UNSIGNED NULL COMMENT 'Usuario de WordPress conectado; NULL = anonimo' AFTER visitor_id,
  ADD KEY idx_wp_user (wp_user_id)";
