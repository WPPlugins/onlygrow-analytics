<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}sessions
  DROP KEY idx_bounce_close,
  ADD KEY idx_bounce_close (is_bounce, pageviews, ended_at)";
