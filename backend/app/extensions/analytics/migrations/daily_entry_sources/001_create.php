<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_entry_sources (
  date        DATE             NOT NULL,
  flag        TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 persona · 1 spam · 2 bot (FlagHelper)',
  resource_id BIGINT UNSIGNED  NOT NULL COMMENT 'resources.id: la pagina de entrada (sessions.landing_resource_id)',
  source      VARCHAR(190)     NOT NULL DEFAULT '' COMMENT 'Fuente: dominio o utm_source ('''' = ninguna)',
  visits      INT UNSIGNED     NOT NULL DEFAULT 0 COMMENT 'Sesiones que empezaron ese dia por esa pagina desde esa fuente',
  PRIMARY KEY (date, resource_id, source, flag),
  KEY idx_resource (resource_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Por dia: pagina de entrada x fuente. Para siempre.'";
