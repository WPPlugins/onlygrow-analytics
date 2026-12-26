<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}resources
  ADD COLUMN post_id BIGINT UNSIGNED NULL COMMENT 'Entrada de WP (url_to_postid); NULL sin resolver, 0 no es entrada' AFTER domain,
  ADD KEY idx_post_id (post_id)";
