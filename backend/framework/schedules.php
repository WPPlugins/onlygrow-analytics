<?php

defined('ABSPATH') || exit;

return [
  [
    'code'        => 'jobs-purge',
    'title'       => 'Purga de datos volátiles',
    'description' => 'Purga lo volátil del sistema: jobs done/failed de más de 7 días, estáticos sin usar '
                   . 'de framework/middle y contadores de throttle caducados. Los estáticos de una extensión '
                   . 'los purga su propia tarea.',
    'target'      => 'maintenance@purgeJobs',
    'cron'        => '0 4 * * *',
    'payload'     => ['days' => 7],
  ],
  [
    'code'        => 'statics-rebuild',
    'title'       => 'Regenerar documentos estáticos',
    'description' => 'Rehace el JSON de los tipos que declaran su lista de ids en el `statics.php` de '
                   . 'su capa. Es la RED del hook de cada modelo: un UPDATE por SQL a mano no dispara '
                   . 'hooks y sin esto el cambio no se vería. Lo que se rehace bajo demanda queda '
                   . 'fuera solo.',
    'target'      => 'maintenance@rebuildStatics',
    'cron'        => '0 */6 * * *',
  ],
];
