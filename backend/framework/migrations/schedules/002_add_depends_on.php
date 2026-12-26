<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}schedules
  ADD COLUMN depends_on VARCHAR(100) NULL
    COMMENT 'code de la tarea (del mismo plugin) que debe haber terminado bien antes que esta. NULL = independiente'
    AFTER cron,
  ADD COLUMN depends_mode VARCHAR(10) NOT NULL DEFAULT 'soft'
    COMMENT 'soft = espera depends_max_waits ticks y luego corre igual (avisando). hard = si el padre no termino bien, se salta la ocurrencia'
    AFTER depends_on,
  ADD COLUMN depends_max_waits TINYINT UNSIGNED NOT NULL DEFAULT 3
    COMMENT 'Cuantos ticks espera al padre antes de rendirse. Con el tick por minuto, 3 = hasta 3 minutos'
    AFTER depends_mode,
  ADD COLUMN waits TINYINT UNSIGNED NOT NULL DEFAULT 0
    COMMENT 'Esperas CONSECUTIVAS de la ocurrencia en curso. Se pone a 0 al encolar: sin esto la espera seria infinita'
    AFTER depends_max_waits";
