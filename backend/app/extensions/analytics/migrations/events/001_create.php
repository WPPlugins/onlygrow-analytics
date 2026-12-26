<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}events (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id  BIGINT UNSIGNED NOT NULL COMMENT 'sessions.id',
  visitor_id  BIGINT UNSIGNED NOT NULL COMMENT 'visitors.id',
  event_type  VARCHAR(100)    NOT NULL COMMENT 'download, outbound o el nombre del evento custom',
  event_data  JSON            NULL,
  occurred_at DATETIME        NOT NULL COMMENT 'Instante del evento (UTC, reloj del navegador)',
  created_at  DATETIME        NOT NULL COMMENT 'Alta (UTC)',
  KEY idx_session (session_id),
  KEY idx_visitor (visitor_id),
  KEY idx_type_occurred (event_type, occurred_at),
  KEY idx_occurred_at (occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Eventos por sesion. Solo crece.'";
