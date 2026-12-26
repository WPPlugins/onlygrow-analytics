<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_campaigns (
  date      DATE             NOT NULL COMMENT 'Día del sitio (Ajustes → Generales)',
  flag      TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 persona · 1 spam · 2 bot (FlagHelper)',
  source    VARCHAR(100)     NOT NULL DEFAULT '' COMMENT 'utm_source',
  medium    VARCHAR(100)     NOT NULL DEFAULT '' COMMENT 'utm_medium',
  campaign  VARCHAR(150)     NOT NULL DEFAULT '' COMMENT 'utm_campaign',
  term      VARCHAR(100)     NOT NULL DEFAULT '' COMMENT 'utm_term',
  content   VARCHAR(100)     NOT NULL DEFAULT '' COMMENT 'utm_content',
  visits    INT UNSIGNED     NOT NULL DEFAULT 0 COMMENT 'Sesiones que empezaron ese día',
  views     INT UNSIGNED     NOT NULL DEFAULT 0 COMMENT 'Páginas vistas de esas sesiones',
  bounces   INT UNSIGNED     NOT NULL DEFAULT 0,
  duration  BIGINT UNSIGNED  NOT NULL DEFAULT 0 COMMENT 'Suma de segundos de esas sesiones',
  PRIMARY KEY (date, source, medium, campaign, term, content, flag)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Campañas (UTM) por día cerrado. Para siempre.'";
