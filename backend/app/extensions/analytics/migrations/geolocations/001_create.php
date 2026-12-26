<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}geolocations (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_hash         CHAR(32)      NOT NULL COMMENT 'md5(ip): clave de la cache',
  continent_code  CHAR(2)       NULL,
  continent       VARCHAR(50)   NULL,
  country_code    CHAR(2)       NULL,
  country         VARCHAR(100)  NULL,
  region_code     VARCHAR(10)   NULL,
  region          VARCHAR(100)  NULL,
  city            VARCHAR(100)  NULL,
  postal_code     VARCHAR(20)   NULL,
  latitude        DECIMAL(10,6) NULL,
  longitude       DECIMAL(10,6) NULL,
  accuracy_radius INT           NULL,
  timezone        VARCHAR(100)  NULL,
  source          VARCHAR(20)   NOT NULL DEFAULT 'unknown' COMMENT 'Base que lo resolvio (dbip, maxmind)',
  created_at      DATETIME      NOT NULL COMMENT 'Alta (UTC)',
  UNIQUE KEY uq_ip_hash (ip_hash),
  KEY idx_country_city (country_code, city)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Cache de geolocalizacion por ip_hash (base .mmdb local).'";
