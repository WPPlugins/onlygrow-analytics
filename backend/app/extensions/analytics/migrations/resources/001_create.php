<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}resources (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  url        VARCHAR(2048) NOT NULL,
  url_hash   CHAR(32)      NOT NULL COMMENT 'md5(url): clave de deduplicacion',
  domain     VARCHAR(255)  NULL,
  title      VARCHAR(500)  NULL     COMMENT 'Ultimo titulo visto',
  created_at DATETIME      NOT NULL COMMENT 'Alta (UTC)',
  updated_at DATETIME      NULL     COMMENT 'Ultimo cambio de titulo (UTC)',
  UNIQUE KEY uq_url_hash (url_hash),
  KEY idx_domain (domain)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Paginas vistas (URL normalizada), deduplicadas por url_hash.'";
