<?php

defined('ABSPATH') || exit;

return [
  'test' => null,

  'limits' => [
    'cloud_api' => [
      'image'    => 5242880,
      'video'    => 16777216,
      'audio'    => 16777216,
      'document' => 104857600,
      'sticker'  => 102400,
    ],
  ],
];
