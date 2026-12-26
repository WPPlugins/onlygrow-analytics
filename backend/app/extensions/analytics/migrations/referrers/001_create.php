<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}referrers (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  domain     VARCHAR(255)  NOT NULL,
  full_url   VARCHAR(2048) NULL,
  url_hash   CHAR(32)      NOT NULL COMMENT 'md5(full_url)',
  created_at DATETIME      NOT NULL COMMENT 'Alta (UTC)',
  UNIQUE KEY uq_url_hash (url_hash),
  KEY idx_domain (domain)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='URLs de origen, deduplicadas por url_hash.'";
