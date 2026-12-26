<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}views (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor_id    BIGINT UNSIGNED   NOT NULL COMMENT 'visitors.id',
  session_id    BIGINT UNSIGNED   NOT NULL COMMENT 'sessions.id',
  resource_id   BIGINT UNSIGNED   NOT NULL COMMENT 'resources.id',
  viewed_at     DATETIME          NOT NULL COMMENT 'Instante de la vista (UTC, reloj del navegador)',
  view_duration INT UNSIGNED      NOT NULL DEFAULT 0 COMMENT 'Segundos en la pagina (ultimo heartbeat)',
  viewport      VARCHAR(20)       NULL     COMMENT 'Ancho x alto de la ventana',
  page_status   SMALLINT UNSIGNED NOT NULL DEFAULT 200 COMMENT '200, 404 o 410 (lo detecta el tracker)',
  plugins       JSON              NULL     COMMENT 'Slugs de plugins mostrados en esta vista (accion view)',
  created_at    DATETIME          NOT NULL COMMENT 'Alta (UTC)',
  KEY idx_visitor (visitor_id),
  KEY idx_session_viewed (session_id, viewed_at),
  KEY idx_resource_viewed (resource_id, viewed_at),
  KEY idx_viewed_at (viewed_at),
  KEY idx_page_status (page_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Vistas de pagina. Solo crece: sin updated_at (view_duration y plugins se actualizan por heartbeat/plugin).'";
