<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}view_plugins (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  view_id     BIGINT UNSIGNED NOT NULL COMMENT 'views.id',
  session_id  BIGINT UNSIGNED NOT NULL COMMENT 'sessions.id',
  plugin_slug VARCHAR(100)    NOT NULL,
  action      VARCHAR(50)     NOT NULL,
  action_data JSON            NULL,
  created_at  DATETIME        NOT NULL COMMENT 'Alta (UTC)',
  KEY idx_view_id (view_id),
  KEY idx_session_id (session_id),
  KEY idx_plugin_action (plugin_slug, action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Acciones de plugins externos por vista. Solo crece.'";
