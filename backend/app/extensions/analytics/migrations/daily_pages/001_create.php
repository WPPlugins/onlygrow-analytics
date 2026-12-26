<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_pages (
  date         DATE            NOT NULL,
  resource_id  BIGINT UNSIGNED NOT NULL COMMENT 'resources.id',
  views        INT UNSIGNED    NOT NULL DEFAULT 0,
  visits       INT UNSIGNED    NOT NULL DEFAULT 0,
  entries      INT UNSIGNED    NOT NULL DEFAULT 0,
  exits        INT UNSIGNED    NOT NULL DEFAULT 0,
  bounces      INT UNSIGNED    NOT NULL DEFAULT 0 COMMENT 'Entradas que rebotaron',
  duration     BIGINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (date, resource_id),
  KEY idx_resource (resource_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Por día y página. Para siempre.'";
