<?php

defined('ABSPATH') || exit;

return [

  'level' => 'debug',

  'enabled' => true,

  'rotation' => 'daily',

  'max_size' => 5 * 1024 * 1024,

  'columns' => ['time', 'level', 'layer', 'module', 'message', 'context', 'source'],

];
