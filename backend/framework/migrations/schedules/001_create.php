<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}schedules (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  plugin       VARCHAR(50)  NOT NULL DEFAULT ''        COMMENT 'Slug del plugin dueno (og()->slug()). Cada plugin ve/dispara solo lo suyo en la BD compartida',
  extension    VARCHAR(50)  NOT NULL DEFAULT ''        COMMENT 'Scope dentro del plugin (ej. fanpages); vacio = general/framework',
  code         VARCHAR(100) NOT NULL                   COMMENT 'Slug estable de la tarea, unico por plugin. Ancla del upsert de las declaradas (no se re-duplican al re-desplegar)',
  title        VARCHAR(150) NOT NULL                   COMMENT 'Titulo visible en la UI',
  description  VARCHAR(255) NULL                        COMMENT 'Que hace esta tarea (para la UI)',
  target       VARCHAR(150) NOT NULL                   COMMENT 'Handler a correr, sintaxis del resolver: ext:handler@metodo. El drenador lo resuelve en proceso',
  payload      LONGTEXT     NULL                        COMMENT 'JSON: argumentos fijos que se pasan al job al encolar (ej. {days:7} para la purga)',
  queue        VARCHAR(50)  NOT NULL DEFAULT 'default' COMMENT 'Carril de og_jobs donde se encola cuando vence',
  cron         VARCHAR(100) NOT NULL                   COMMENT 'Expresion cron linux (min hora dia mes dow). Fuente unica del horario; la UI compila lo visual a esto',
  enabled      TINYINT(1)   NOT NULL DEFAULT 1         COMMENT '1=activa, 0=pausada. Editable por el usuario; el re-sync de una declarada NO lo pisa',
  run_once     TINYINT(1)   NOT NULL DEFAULT 0         COMMENT '1=tras encolar una vez se desactiva (tarea de un solo disparo). 0=recurrente infinita',
  source       VARCHAR(15)  NOT NULL DEFAULT 'manual'  COMMENT 'declared (de un schedules.php, pre-configurada) | manual (agregada por el usuario)',
  last_run_at  DATETIME     NULL                        COMMENT 'Ultima vez que vencio y se encolo (UTC). Para la UI (ultima corrida)',
  last_status  VARCHAR(15)  NULL                        COMMENT 'Resultado del ultimo disparo: queued|skipped|error. El resultado del JOB en si vive en og_jobs',
  next_run_at  DATETIME     NULL                        COMMENT 'Proximo vencimiento (UTC), calculado del cron. El tick filtra enabled=1 AND next_run_at <= NOW()',
  created_at   DATETIME     NOT NULL                   COMMENT 'Alta del registro (UTC)',
  updated_at   DATETIME     NULL                        COMMENT 'Ultima modificacion (UTC)',
  UNIQUE KEY uq_sched_plugin_code (plugin, code),
  KEY idx_sched_due (plugin, enabled, next_run_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Cron del sistema: definiciones recurrentes (infraestructura). Una tabla para N plugins (plugin/extension). Vencida engendra un job en og_jobs. Fuentes declared|manual; el upsert de declared no pisa cron/enabled del usuario. Sin papelera.'";
