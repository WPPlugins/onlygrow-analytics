<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}monthly_visitors (
  month    DATE             NOT NULL COMMENT 'Primer dia del mes (local del sitio)',
  flag     TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 persona · 1 spam · 2 bot (FlagHelper)',
  dim      VARCHAR(12)      NOT NULL COMMENT 'site · page · entry · source · channel · country · region · city · device · os · browser',
  k        VARCHAR(190)     NOT NULL DEFAULT '' COMMENT 'La fila (vacio en site)',
  visitors INT UNSIGNED     NOT NULL DEFAULT 0 COMMENT 'Personas distintas del mes',
  PRIMARY KEY (month, dim, k, flag)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Visitantes unicos por mes y fila. Para siempre.'";
