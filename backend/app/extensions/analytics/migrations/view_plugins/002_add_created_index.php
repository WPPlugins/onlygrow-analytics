<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}view_plugins ADD KEY idx_created_at (created_at)";
