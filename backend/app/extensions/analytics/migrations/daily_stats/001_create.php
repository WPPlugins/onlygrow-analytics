<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_stats (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  date            DATE            NOT NULL COMMENT 'Dia (UTC)',
  resource_id     BIGINT UNSIGNED NOT NULL,
  referrer_id     INT UNSIGNED    NOT NULL DEFAULT 0 COMMENT '0 = trafico directo (no NULL: un NULL rompe el UNIQUE)',
  device_type     ENUM('Desktop','Mobile','Tablet','Bot','Unknown') NOT NULL DEFAULT 'Unknown',
  pageviews       INT UNSIGNED    NOT NULL DEFAULT 0,
  unique_visitors INT UNSIGNED    NOT NULL DEFAULT 0,
  sessions        INT UNSIGNED    NOT NULL DEFAULT 0,
  bounces         INT UNSIGNED    NOT NULL DEFAULT 0,
  total_duration  INT UNSIGNED    NOT NULL DEFAULT 0 COMMENT 'Segundos',
  created_at      DATETIME        NOT NULL COMMENT 'Alta (UTC)',
  updated_at      DATETIME        NULL     COMMENT 'Ultimo recalculo (UTC)',
  UNIQUE KEY uq_daily_stat (date, resource_id, referrer_id, device_type),
  KEY idx_resource (resource_id),
  KEY idx_referrer (referrer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Agregado diario de dias cerrados. referrer_id 0 = directo; NOT NULL para que el UNIQUE funcione.'";
