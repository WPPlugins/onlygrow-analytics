<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}devices
  MODIFY COLUMN device_type VARCHAR(20) NOT NULL DEFAULT 'Unknown',
  ADD COLUMN brand           VARCHAR(50) NULL COMMENT 'Marca del equipo (Apple, Samsung…)' AFTER device_type,
  ADD COLUMN browser_version VARCHAR(20) NULL AFTER browser,
  ADD COLUMN engine          VARCHAR(30) NULL COMMENT 'Blink, WebKit, Gecko…' AFTER browser_version,
  ADD COLUMN os_version      VARCHAR(20) NULL AFTER os,
  ADD COLUMN hints           VARCHAR(255) NULL COMMENT 'Sec-CH-UA tal cual llego (marca real del navegador)' AFTER user_agent,
  ADD COLUMN list_version    VARCHAR(40) NULL COMMENT 'Version de la lista que lo clasifico; NULL = heuristica' AFTER hints,
  ADD KEY idx_list_version (list_version)";
