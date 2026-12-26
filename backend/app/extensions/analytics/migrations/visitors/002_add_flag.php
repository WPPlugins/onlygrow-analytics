<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}visitors
  ADD COLUMN flag TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 persona · 1 spam · 2 bot (su primera visita)' AFTER last_seen_at,
  DROP KEY idx_first_seen,
  ADD KEY idx_first_seen (first_seen_at, flag)";
