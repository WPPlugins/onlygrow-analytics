<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}daily_sources
  ADD COLUMN flag TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 persona · 1 spam · 2 bot (FlagHelper)' AFTER date,
  DROP PRIMARY KEY,
  ADD PRIMARY KEY (date, channel, source, flag)";
