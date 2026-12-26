<?php

defined('ABSPATH') || exit;

return [
  'abilities' => [
    'roles.manage' => ['label' => 'Administrar roles y permisos', 'group' => 'Sistema', 'kind' => 'action'],
  ],
  'roles' => [
    'admin' => ['name' => 'Administrador', 'abilities' => ['*']],
    'user'  => ['name' => 'Usuario', 'abilities' => []],
  ],
];
