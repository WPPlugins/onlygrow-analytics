<?php

defined('ABSPATH') || exit;

return "CREATE TABLE IF NOT EXISTS {prefix}roles (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plugin     VARCHAR(50)  NOT NULL                COMMENT 'Slug del plugin dueño (og()->slug()): cada plugin tiene sus roles',
  slug       VARCHAR(50)  NOT NULL                COMMENT 'Identificador del rol (admin, seller…). Es lo que guarda users.role',
  name       VARCHAR(100) NOT NULL                COMMENT 'Nombre para enseñar en la UI',
  abilities  LONGTEXT     NOT NULL                COMMENT 'JSON: lista de permisos (sales.view) o comodines (sales.*, *). Si la fila existe, MANDA sobre lo declarado en permissions.php',
  created_at DATETIME     NOT NULL                COMMENT 'Alta del registro (UTC)',
  updated_at DATETIME     NULL                    COMMENT 'Última modificación (UTC)',
  UNIQUE KEY uq_roles_plugin_slug (plugin, slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Roles de permisos editados o creados desde la UI (og()->guard). Los de fábrica viven en permissions.php y solo tienen fila si alguien los editó.'";
