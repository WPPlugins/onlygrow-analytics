<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_excluded (
  date   DATE         NOT NULL,
  reason VARCHAR(20)  NOT NULL COMMENT 'no_ua · user_agent · ip · rule · country (Collector::REASONS)',
  views  INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Vistas descartadas ese dia por ese motivo',
  PRIMARY KEY (date, reason)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Vistas descartadas por las reglas, por dia y motivo. Para siempre.'";
