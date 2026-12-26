<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}schedules
  ADD COLUMN depends_max_age SMALLINT UNSIGNED NULL
    COMMENT 'Edad maxima EN MINUTOS del ultimo trabajo terminado del padre para darlo por valido. NULL = basta con que haya terminado desde la ultima corrida de esta tarea. Se elige como la cadencia del padre + margen'
    AFTER depends_mode";
