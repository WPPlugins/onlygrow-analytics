<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_plugins (
  date         DATE            NOT NULL,
  plugin_slug  VARCHAR(100)    NOT NULL,
  action       VARCHAR(50)     NOT NULL,
  resource_id  BIGINT UNSIGNED NOT NULL DEFAULT 0,
  actions      INT UNSIGNED    NOT NULL DEFAULT 0,
  visits       INT UNSIGNED    NOT NULL DEFAULT 0,
  PRIMARY KEY (date, plugin_slug, action, resource_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Por día, plugin, acción y página. Para siempre.'";
