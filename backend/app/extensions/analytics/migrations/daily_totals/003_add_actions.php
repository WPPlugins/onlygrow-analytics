<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}daily_totals
  ADD COLUMN actions     INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Vistas + eventos + acciones de plugins de esas sesiones' AFTER duration,
  ADD COLUMN max_actions INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Acciones de la sesion mas enganchada del dia' AFTER actions";
