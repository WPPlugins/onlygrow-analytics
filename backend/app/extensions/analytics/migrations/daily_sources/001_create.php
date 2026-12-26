<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_sources (
  date     DATE         NOT NULL,
  channel  VARCHAR(40)  NOT NULL COMMENT 'id del canal (direct, organic_search…)',
  source   VARCHAR(190) NOT NULL DEFAULT '' COMMENT 'Fuente: dominio o utm_source ('''' = ninguna)',
  visits   INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (date, channel, source)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Por día y origen. Para siempre.'";
