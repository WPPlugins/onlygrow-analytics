<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}retention_cohorts (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cohort_type       ENUM('weekly','monthly') NOT NULL,
  cohort_period     VARCHAR(10)      NOT NULL COMMENT 'Ej: 2026-W10 o 2026-03',
  period_number     TINYINT UNSIGNED NOT NULL COMMENT '0 = periodo de adquisicion, 1 = el siguiente...',
  visitors_acquired INT UNSIGNED     NOT NULL DEFAULT 0,
  visitors_returned INT UNSIGNED     NOT NULL DEFAULT 0,
  retention_rate    DECIMAL(5,2)     NOT NULL DEFAULT 0.00,
  calculated_at     DATETIME         NOT NULL COMMENT 'Ultimo calculo (UTC)',
  UNIQUE KEY uq_cohort (cohort_type, cohort_period, period_number),
  KEY idx_calculated (calculated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Cohortes de retencion precalculadas cada retention_interval_hours.'";
