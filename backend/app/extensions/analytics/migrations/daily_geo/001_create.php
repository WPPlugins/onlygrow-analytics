<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_geo (
  date          DATE         NOT NULL,
  country_code  CHAR(2)      NOT NULL DEFAULT '',
  region        VARCHAR(100) NOT NULL DEFAULT '',
  city          VARCHAR(100) NOT NULL DEFAULT '',
  visits        INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (date, country_code, region, city)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Por día y lugar. Para siempre.'";
