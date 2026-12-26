<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}sessions (
  id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor_id          BIGINT UNSIGNED NOT NULL COMMENT 'visitors.id',
  session_token       VARCHAR(64)     NOT NULL COMMENT 'Token de la pestana (sessionStorage)',
  referrer_id         INT UNSIGNED    NULL     COMMENT 'referrers.id; NULL = trafico directo',
  landing_resource_id BIGINT UNSIGNED NULL     COMMENT 'resources.id de la pagina de entrada',
  device_id           INT UNSIGNED    NULL     COMMENT 'devices.id',
  ip                  VARCHAR(45)     NULL     COMMENT 'IP del visitante (resuelve la geo)',
  geo_id              INT UNSIGNED    NULL     COMMENT 'geolocations.id; NULL = sin base de IPs o IP privada',
  utm_source          VARCHAR(255)    NULL,
  utm_medium          VARCHAR(255)    NULL,
  utm_campaign        VARCHAR(255)    NULL,
  utm_term            VARCHAR(255)    NULL,
  utm_content         VARCHAR(255)    NULL,
  entry_params        JSON            NULL     COMMENT 'Parametros de entrada permitidos (track_url_params: fbclid, gclid, ref...)',
  started_at          DATETIME        NOT NULL COMMENT 'Primera vista de la sesion (UTC)',
  ended_at            DATETIME        NULL     COMMENT 'Ultima vista de la sesion (UTC)',
  pageviews           INT UNSIGNED    NOT NULL DEFAULT 0,
  duration            INT UNSIGNED    NOT NULL DEFAULT 0 COMMENT 'Segundos, sumados por heartbeat',
  is_bounce           TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = una sola vista y sesion ya cerrada',
  created_at          DATETIME        NOT NULL COMMENT 'Alta (UTC)',
  updated_at          DATETIME        NULL     COMMENT 'Ultima modificacion (UTC)',
  UNIQUE KEY uq_session_token (session_token),
  KEY idx_visitor (visitor_id),
  KEY idx_started_at (started_at),
  KEY idx_referrer (referrer_id),
  KEY idx_device (device_id),
  KEY idx_visitor_started (visitor_id, started_at),
  KEY idx_utm_source_medium (utm_source, utm_medium),
  KEY idx_utm_campaign (utm_campaign),
  KEY idx_geo_id (geo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Sesiones: origen (referrer/UTM), dispositivo, geo, paginas y duracion.'";
