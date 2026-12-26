<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}jobs (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  plugin       VARCHAR(50)  NOT NULL DEFAULT ''        COMMENT 'Slug del plugin dueno (og()->slug()). Aisla los trabajos de un plugin de los de otro en la BD compartida. Un worker drena solo lo suyo',
  extension    VARCHAR(50)  NOT NULL DEFAULT ''        COMMENT 'Scope dentro del plugin (ej. fanpages); vacio = general/middle. Namespacing como og_options',
  queue        VARCHAR(50)  NOT NULL DEFAULT 'default' COMMENT 'Carril logico (ai|mail|default): permite drenar/priorizar por tipo sin que uno lento tape a otro',
  job          VARCHAR(150) NOT NULL                   COMMENT 'Que ejecutar, sintaxis del resolver: ext:handler@metodo (ej. fanpages:fb-sentiment@classify). Sin registro de clases',
  payload      LONGTEXT     NULL                        COMMENT 'JSON: argumentos del handler (ej. {comment_id:123}). Serializado por el helper',
  context      LONGTEXT     NULL                        COMMENT 'JSON: el mundo en que corre (user_id, locale, timezone) — un job no tiene peticion ni sesion; se restaura antes de invocar',
  user_id      INT          NULL                        COMMENT 'Dueno del trabajo (columna real, indexada, no dentro de context): se filtra y consulta. FK logica a users',
  state        VARCHAR(15)  NOT NULL DEFAULT 'pending' COMMENT 'Ciclo de vida: pending -> reserved -> done|failed. NO es status (0/1 activo): es otro eje',
  attempts     TINYINT      NOT NULL DEFAULT 0         COMMENT 'Intentos ya realizados. Sube en cada corrida',
  max_attempts TINYINT      NOT NULL DEFAULT 3         COMMENT 'Tope de intentos antes de marcar failed definitivo',
  unique_key   VARCHAR(191) NULL                        COMMENT 'Clave de dedupe al ENCOLAR (UNIQUE). NULL = sin dedupe (se permiten repetidos). 191 = limite de indice utf8mb4',
  available_at DATETIME     NOT NULL                   COMMENT 'Cuando PUEDE correr (UTC): ahora al encolar, futuro para agendados, +backoff al reintentar. El drenador filtra <= NOW()',
  reserved_at  DATETIME     NULL                        COMMENT 'Cuando un worker lo tomo (UTC). Para detectar zombies: reserved viejo = worker que murio con el job tomado',
  result       LONGTEXT     NULL                        COMMENT 'JSON: resultado del exito o el error del ultimo intento. Para consultar estado (patron job_id + polling)',
  created_at   DATETIME     NOT NULL                   COMMENT 'Alta del registro (UTC)',
  updated_at   DATETIME     NULL                        COMMENT 'Ultima modificacion (UTC)',
  UNIQUE KEY uq_jobs_unique (unique_key),
  KEY idx_jobs_drain (plugin, queue, state, available_at),
  KEY idx_jobs_user (user_id),
  KEY idx_jobs_reserved (state, reserved_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Cola de trabajos diferidos del framework (infraestructura). Una tabla para N plugins, separados por plugin/extension/queue. Volatil (sin papelera): procesado se purga. state (ciclo de vida) != status. Idempotente al encolar por unique_key.'";
