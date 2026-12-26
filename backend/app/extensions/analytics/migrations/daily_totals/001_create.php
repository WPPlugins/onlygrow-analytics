<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_totals (
  date          DATE         NOT NULL COMMENT 'Día del sitio (Ajustes → Generales)',
  views         INT UNSIGNED NOT NULL DEFAULT 0,
  visits        INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Sesiones que empezaron ese día',
  visitors      INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Distintos de ESE día (no sumable en un rango)',
  new_visitors  INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Vistos por 1.ª vez ese día (sumable)',
  bounces       INT UNSIGNED NOT NULL DEFAULT 0,
  duration      BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Suma de segundos de esas sesiones',
  created_at    DATETIME     NOT NULL,
  PRIMARY KEY (date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Totales por día cerrado. Para siempre.'";
