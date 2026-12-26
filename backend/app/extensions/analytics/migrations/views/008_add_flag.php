<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}views
  ADD COLUMN flag TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 persona · 1 spam de referrers · 2 bot (= su sesión)' AFTER page_status,
  DROP KEY idx_viewed_resource_session,
  ADD KEY idx_viewed_resource_session (viewed_at, resource_id, session_id, page_status, flag),
  DROP KEY idx_resource_viewed_session,
  ADD KEY idx_resource_viewed_session (resource_id, viewed_at, session_id, flag)";
