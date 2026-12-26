<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}visitors (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor_token VARCHAR(64) NOT NULL COMMENT 'Token del navegador (uuid en localStorage, o hash de la huella si esta activada)',
  first_seen_at DATETIME    NOT NULL COMMENT 'Primera vista (UTC)',
  last_seen_at  DATETIME    NOT NULL COMMENT 'Ultima vista (UTC)',
  created_at    DATETIME    NOT NULL COMMENT 'Alta (UTC)',
  UNIQUE KEY uq_visitor_token (visitor_token),
  KEY idx_first_seen (first_seen_at),
  KEY idx_last_seen (last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Visitantes unicos por visitor_token. Sin updated_at: last_seen_at es lo que cambia.'";
