<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}schedules
  CHANGE COLUMN depends_max_age depends_fresh SMALLINT UNSIGNED NULL
    COMMENT 'Minutos de frescura exigidos al ultimo trabajo terminado del padre. NULL = basta con que haya terminado desde la ultima corrida de esta tarea. Se elige como la cadencia del padre + margen',
  DROP COLUMN depends_mode,
  DROP COLUMN depends_max_waits,
  DROP COLUMN waits";
