<?php

defined('ABSPATH') || exit;

return "ALTER TABLE {prefix}migrations
  MODIFY plugin    VARCHAR(64)  NOT NULL   COMMENT 'Slug del plugin que la corrio. Varios plugins OnlyGrow comparten base: esto evita que la migracion de uno cuente como corrida para otro',
  MODIFY migration VARCHAR(255) NOT NULL   COMMENT 'Clave de la migracion: tabla/NNN (ej. credentials/003_add_comments). NO incluye la extension a proposito, asi mover una migracion de capa NO la re-ejecuta',
  MODIFY ran_at    DATETIME     NOT NULL   COMMENT 'Cuando se ejecuto (UTC)',
  COMMENT='Registro de migraciones ya ejecutadas: es lo que hace idempotente a GET /_og/migrate. La crea OgMigrator, no una migracion (es la excepcion del sistema). Cada entorno tiene la suya: local y produccion se migran por separado.'";
