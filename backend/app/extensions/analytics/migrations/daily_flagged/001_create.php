<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}daily_flagged (
  date        DATE             NOT NULL,
  flag        TINYINT UNSIGNED NOT NULL COMMENT '1 spam de referrers · 2 bot',
  referrer_id INT UNSIGNED     NOT NULL DEFAULT 0 COMMENT 'referrers.id (0 = sin referrer)',
  device_id   INT UNSIGNED     NOT NULL DEFAULT 0 COMMENT 'devices.id (0 = sin dispositivo)',
  visits      INT UNSIGNED     NOT NULL DEFAULT 0,
  views       INT UNSIGNED     NOT NULL DEFAULT 0,
  PRIMARY KEY (date, flag, referrer_id, device_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Spam y bots por día. Para siempre.'";
