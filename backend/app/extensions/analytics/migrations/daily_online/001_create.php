<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_online (
  date     DATE              NOT NULL,
  hour     TINYINT UNSIGNED  NOT NULL COMMENT 'Hora local del sitio, 0-23',
  peak     SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Pico a la vez, solo personas (flag 0)',
  peak_all SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Pico a la vez, spam y bots incluidos',
  PRIMARY KEY (date, hour)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Pico de visitantes en linea por hora. Para siempre.'";
