<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}devices (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  device_type     ENUM('Desktop','Mobile','Tablet','Bot','Unknown') NOT NULL DEFAULT 'Unknown',
  browser         VARCHAR(100) NULL,
  os              VARCHAR(100) NULL,
  user_agent      TEXT         NULL,
  user_agent_hash CHAR(32)     NOT NULL COMMENT 'md5(user_agent)',
  created_at      DATETIME     NOT NULL COMMENT 'Alta (UTC)',
  UNIQUE KEY uq_user_agent_hash (user_agent_hash),
  KEY idx_type (device_type),
  KEY idx_browser (browser),
  KEY idx_os (os)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='User agents deduplicados por hash, con tipo, navegador y SO.'";
