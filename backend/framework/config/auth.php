<?php

defined('ABSPATH') || exit;

return [

  'store' => 'sessions',

  'ttl' => 7 * 24 * 3600,

  'register' => false,

  'login_throttle' => ['max' => 5, 'lock_minutes' => 15],

  'dev_token' => null,

  'dev_user_id' => null,

];
