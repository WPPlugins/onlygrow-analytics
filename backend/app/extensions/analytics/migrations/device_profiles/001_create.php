<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}device_profiles (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor_token     VARCHAR(64)  NOT NULL,
  timezone          VARCHAR(100) NULL,
  device_memory     FLOAT        NULL,
  touch_support     TINYINT(1)   NULL,
  color_depth       INT          NULL,
  languages         VARCHAR(500) NULL,
  do_not_track      VARCHAR(10)  NULL,
  cookie_enabled    TINYINT(1)   NULL,
  avail_width       INT          NULL,
  avail_height      INT          NULL,
  audio_fingerprint VARCHAR(100) NULL COMMENT 'Solo con la huella extendida activada',
  fonts_detected    TEXT         NULL COMMENT 'Solo con la huella extendida activada',
  created_at        DATETIME     NOT NULL COMMENT 'Alta (UTC)',
  updated_at        DATETIME     NULL     COMMENT 'Ultima modificacion (UTC)',
  UNIQUE KEY uq_visitor_token (visitor_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Perfil del dispositivo por visitor_token. audio/fonts solo si la huella extendida esta activada.'";
