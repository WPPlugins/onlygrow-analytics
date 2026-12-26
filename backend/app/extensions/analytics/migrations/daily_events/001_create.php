<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_events (
  date         DATE            NOT NULL,
  event_type   VARCHAR(100)    NOT NULL,
  resource_id  BIGINT UNSIGNED NOT NULL DEFAULT 0,
  events       INT UNSIGNED    NOT NULL DEFAULT 0,
  visits       INT UNSIGNED    NOT NULL DEFAULT 0,
  PRIMARY KEY (date, event_type, resource_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Por día, evento y página. Para siempre.'";
