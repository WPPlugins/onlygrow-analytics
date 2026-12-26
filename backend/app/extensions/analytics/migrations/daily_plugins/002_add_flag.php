<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}daily_plugins
  ADD COLUMN flag TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 persona · 1 spam · 2 bot (FlagHelper)' AFTER date,
  DROP PRIMARY KEY,
  ADD PRIMARY KEY (date, plugin_slug, action, resource_id, flag)";
