<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_devices (
  date         DATE         NOT NULL,
  device_type  VARCHAR(20)  NOT NULL,
  browser      VARCHAR(100) NOT NULL,
  os           VARCHAR(100) NOT NULL,
  visits       INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (date, device_type, browser, os)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Por día y dispositivo. Para siempre.'";
