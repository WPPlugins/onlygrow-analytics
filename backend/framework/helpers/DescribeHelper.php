<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class DescribeHelper implements OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework', 'module' => 'describe'];

  private const CASTS = [
    'string' => true, 'text'  => true, 'int' => true, 'bool' => true,
    'email'  => true, 'url'   => true, 'phone' => true, 'date' => true,
    'float'  => true,
  ];

  private const FORMATS = ['email' => 'email', 'url' => 'url', 'phone' => 'phone', 'date' => 'date'];

  private array $uniqueFields = [];
  private array $uniqueScope  = [];

  public function apply(object $pipe, array $describe, ?int $id = null): object {
    if ($id === null) {
      $pipe = $this->applyDefaults($pipe, $describe);
    }
    foreach ($describe as $field => $spec) {
      if (str_contains($field, '.')) {
        continue;
      }
      $spec = is_array($spec) ? $spec : [];

      $pipe = $this->normalize($pipe, $field, $spec);
      $pipe = $this->validateEnum($pipe, $field, $spec);
      $pipe = $this->validateRules($pipe, $field, $spec);
    }
    return $pipe;
  }

  private function validateRules(object $pipe, string $field, array $spec): object {
    $type  = (string) ($spec['type'] ?? 'string');
    $valid = $this->og->validation;
    $escalar = fn ($v) => !is_array($v) && !is_object($v);

    if (isset(self::FORMATS[$type])) {
      $method = self::FORMATS[$type];
      $pipe   = $pipe->validate(
        $field,
        fn ($v) => $v === '' || $v === null || !$escalar($v) || $valid->$method((string) $v),
        $this->og->lang->get("validation.{$type}", ['field' => $field])
      );
    }

    $numeric = ($type === 'int' || $type === 'float');
    $sinFijar = fn ($v) => $numeric && ($v === null || $v === '');
    if (isset($spec['min'])) {
      $min  = $spec['min'];
      $pipe = $pipe->validate(
        $field,
        fn ($v) => !$escalar($v) || $sinFijar($v) ||
          ($numeric ? (float) $v >= (float) $min : mb_strlen((string) $v) >= (int) $min),
        $this->og->lang->get($numeric ? 'validation.min' : 'validation.min_length',
          ['field' => $field, 'min' => $min])
      );
    }
    if (isset($spec['max'])) {
      $max  = $spec['max'];
      $pipe = $pipe->validate(
        $field,
        fn ($v) => !$escalar($v) || $sinFijar($v) ||
          ($numeric ? (float) $v <= (float) $max : mb_strlen((string) $v) <= (int) $max),
        $this->og->lang->get($numeric ? 'validation.max' : 'validation.max_length',
          ['field' => $field, 'max' => $max])
      );
    }
    return $pipe;
  }

  private function applyDefaults(object $pipe, array $describe): object {
    $defaults = [];
    foreach ($describe as $field => $spec) {
      if (!str_contains($field, '.') && is_array($spec) && isset($spec['default'])) {
        $defaults[$field] = $spec['default'];
      }
    }
    return $defaults === [] ? $pipe : $pipe->defaults($defaults);
  }

  private function normalize(object $pipe, string $field, array $spec): object {
    $type    = (string) ($spec['type'] ?? 'string');
    $lower   = !empty($spec['lower']);
    $upper   = !empty($spec['upper']);
    $default = $spec['default'] ?? null;

    if (!isset(self::CASTS[$type]) && !$lower && !$upper && $default === null) {
      return $pipe;
    }

    $lower = $lower || $type === 'email';

    return $pipe->map($field, function ($v) use ($type, $lower, $upper, $default) {
      if (is_array($v) || is_object($v)) {
        return $v;
      }
      $vacio = ($v === '' || $v === null);
      $v = match ($type) {
        'int'                          => $vacio ? null : (int) $v,
        'float'                        => $vacio ? null : (float) $v,
        'bool'                         => (int) (bool) $v,
        'string', 'text', 'email',
        'url', 'phone', 'date'         => trim((string) $v),
        default                        => $v,
      };
      if ($lower && is_string($v)) {
        $v = strtolower($v);
      }
      if ($upper && is_string($v)) {
        $v = strtoupper($v);
      }
      return ($vacio && $default !== null) ? $default : $v;
    });
  }

  private function validateEnum(object $pipe, string $field, array $spec): object {
    if (!isset($spec['enum'])) {
      return $pipe;
    }
    $values = $this->enumValues($spec);
    if ($values === []) {
      return $pipe;
    }
    $message = $this->og->lang->get(
      (string) ($spec['message'] ?? 'validation.in'),
      ['field' => $field, 'values' => implode(', ', $values)]
    );
    if (!isset($spec['message'])) {
      $message .= ' (' . implode(', ', $values) . ')';
    }

    return $pipe->validate($field, fn ($v) => in_array((string) $v, $values, true), $message);
  }

  public function enumValues(array $spec): array {
    $enum = $spec['enum'] ?? null;
    if ($enum === null) {
      return [];
    }

    $list = is_array($enum) ? $enum : $this->resolveEnum((string) $enum);

    $out = [];
    foreach ($list as $item) {
      $out[] = is_array($item) ? (string) ($item['value'] ?? '') : (string) $item;
    }
    $out = array_values(array_filter($out, fn ($v) => $v !== ''));

    return array_values(array_diff($out, (array) ($spec['exclude'] ?? [])));
  }

  private function resolveEnum(string $pointer): array {
    $isHandler = str_starts_with($pointer, 'handler:');
    if ($isHandler) {
      $pointer = substr($pointer, 8);
      $cut     = strrpos($pointer, ':');
      [$target, $method] = $cut === false ? ['', ''] : [substr($pointer, 0, $cut), substr($pointer, $cut + 1)];
    } else {
      [$target, $method] = array_pad(explode(':', $pointer, 2), 2, '');
    }
    if ($target === '' || $method === '') {
      return [];
    }
    try {
      $result = $isHandler
        ? $this->og->handler($target)->$method()
        : $this->og->helper($target)->$method();
      return is_array($result) ? $result : [];
    } catch (\Throwable $e) {
      $this->og->log->error('enum no resuelto', [
        'pointer' => $pointer, 'error' => $e->getMessage(),
      ], self::LOG);
      return [];
    }
  }

  public function catalog(array $resources): array {
    $out = [];
    foreach ($resources as $entry) {
      $name = trim((string) ($entry['path'] ?? ''), '/');
      if ($name === '') {
        continue;
      }
      $decl  = $this->declarationOf((string) ($entry['controller'] ?? ''));
      $out[] = [
        'resource' => $name,
        'path'     => $entry['path'],
        'about'    => (string) ($decl['about'] ?? ''),
      ];
    }
    return $out;
  }

  public function resource(array $entry): array {
    $path       = (string) ($entry['path'] ?? '');
    $controller = (string) ($entry['controller'] ?? '');
    $decl       = $this->declarationOf($controller);
    if ($decl === []) {
      return [];
    }

    $trash = $this->usesTrash((string) ($decl['model'] ?? ''));

    $fillable = array_values((array) ($decl['fillable'] ?? []));
    $filters  = array_values(array_diff($fillable, (array) ($decl['hidden'] ?? [])));

    $query = [
      'page'     => 'Página (empieza en 1).',
      'per_page' => 'Filas por página (default 50). Toda lista está acotada.',
      'sort'     => 'Campo por el que ordenar.',
      'order'    => 'ASC | DESC.',
      'fields'   => 'Solo estas columnas: "id,name". Pídelo siempre que no necesites la fila entera.',
    ];
    if ($trash) {
      $query['trashed'] = 'only (solo eliminados) | with (vivos + eliminados).';
    }
    $searchable = array_values((array) ($decl['searchable'] ?? []));
    if ($searchable) {
      $query['search'] = 'Busca TEXTO PARCIAL en: ' . implode(', ', $searchable)
        . '. Es lo que hay que usar para encontrar una fila por su nombre; los ?campo=valor de '
        . '"filters" son de igualdad exacta.';
    }

    $ops = [
      ['op' => 'list',   'method' => 'GET',    'path' => $path,
       'query' => $query, 'filters' => $filters,
       'note'  => 'Filtra por igualdad con ?campo=valor sobre cualquier campo de "filters".'],
      ['op' => 'show',   'method' => 'GET',    'path' => "{$path}/{id}"],
      ['op' => 'create', 'method' => 'POST',   'path' => $path],
      ['op' => 'update', 'method' => 'PUT',    'path' => "{$path}/{id}",
       'note' => 'Parcial: manda SOLO los campos que cambian.'],
      ['op' => 'delete', 'method' => 'DELETE', 'path' => "{$path}/{id}",
       'note' => $trash ? 'A la papelera, recuperable con restore.' : 'Borrado físico.'],
    ];
    if ($trash) {
      $ops[] = ['op' => 'restore', 'method' => 'POST',   'path' => "{$path}/{id}/restore"];
      $ops[] = ['op' => 'destroy', 'method' => 'DELETE', 'path' => "{$path}/{id}/force",
                'note' => 'Borrado FÍSICO, no se deshace.'];
    }

    $owned = $this->isOwned($controller);

    $this->uniqueFields = [];
    $this->uniqueScope  = [];
    foreach ((array) ($decl['ownerUnique'] ?? []) as $u) {
      $group = (array) $u;
      foreach ($group as $field) {
        $this->uniqueFields[] = $field;
        $others = array_values(array_diff($group, [$field]));
        $this->uniqueScope[$field] = $others === []
          ? 'por usuario'
          : 'por usuario, EN COMBINACIÓN con: ' . implode(' + ', $others)
            . ' (este campo suelto SÍ se puede repetir)';
      }
    }
    if ($this->uniqueFields === []) {
      foreach ((array) ($decl['unique'] ?? []) as $field) {
        $this->uniqueFields[]      = $field;
        $this->uniqueScope[$field] = 'global';
      }
    }

    $disabled = (array) ($decl['disabled'] ?? []);
    foreach ($ops as $k => $o) {
      if (isset($disabled[$o['op']])) {
        $ops[$k]['available'] = false;
        $ops[$k]['note']      = $disabled[$o['op']];
      }
    }

    return array_filter([
      'resource'   => trim($path, '/'),
      'path'       => $path,
      'about'      => (string) ($decl['about'] ?? ''),
      'owned'      => $owned,
      'self_only'  => !empty($decl['self_only']) ?: null,
      'access'     => $decl['access'] ?? null,
      'owner'      => $owned ? array_filter([
        'field'   => (string) ($decl['owner'] ?? 'user_id'),
        'forced'  => true,
        'user_id' => (int) $this->og->auth->id(),
        'note'    => 'Las filas son del usuario de la sesión. Un valor enviado en el cuerpo '
                   . 'se IGNORA: no preguntes de quién será, dilo.',
        'act_as'  => $this->og->auth->isOperator()
          ? '?as_user={ref} (o {"as_user":ref}) opera sobre OTRO usuario. `ref` = id, email exacto '
          . 'o nombre (si es inequívoco; ambiguo o desconocido se ignora). Eres el operador del '
          . 'sistema, así que puedes usarlo — di SIEMPRE sobre quién vas a operar, y usa '
          . '?dry_run para enseñar el user_id destino antes de escribir.'
          : null,
      ]) : null,
      'trash'      => $trash,
      'required'   => array_values((array) ($decl['required'] ?? [])),
      'constraints' => ($decl['constraints'] ?? []) ?: null,
      'read_only'  => ($decl['read_only'] ?? []) ?: null,
      'workflow'   => ($decl['workflow'] ?? []) ?: null,
      'routes'     => ($decl['routes'] ?? []) ?: null,
      'explain'    => ($decl['explain'] ?? []) ?: null,
      'fields'     => $this->fields((array) ($decl['describe'] ?? []), (array) ($decl['required'] ?? [])),
      'accepts'    => $fillable,
      'operations' => $ops,
    ], fn ($v) => $v !== null);
  }

  private function declarationOf(string $controller): array {
    if ($controller === '') {
      return [];
    }
    try {
      $obj = $this->og->controller($controller);
      return method_exists($obj, 'declaration') ? $obj::declaration() : [];
    } catch (\Throwable $e) {
      $this->og->log->error('controller no resuelto para el manifiesto', [
        'controller' => $controller, 'error' => $e->getMessage(),
      ], self::LOG);
      return [];
    }
  }

  private function isOwned(string $controller): bool {
    try {
      return is_subclass_of($this->og->controller($controller), 'OwnedController');
    } catch (\Throwable) {
      return false;
    }
  }

  private function usesTrash(string $model): bool {
    if ($model === '') {
      return false;
    }
    try {
      return (bool) $this->og->loadModel($model)::usesSoftDeletes();
    } catch (\Throwable) {
      return false;
    }
  }

  public function fields(array $describe, array $required = []): array {
    $out = [];
    foreach ($describe as $field => $spec) {
      $spec = is_array($spec) ? $spec : [];
      $row  = ['field' => $field, 'type' => (string) ($spec['type'] ?? 'string')];

      if (in_array($field, $required, true)) {
        $row['required'] = true;
      }
      if (in_array($field, $this->uniqueFields, true)) {
        $row['unique'] = $this->uniqueScope[$field] ?? 'global';
      }
      if (str_contains($field, '.')) {
        $row['in'] = strtok($field, '.');
      }
      if (isset($spec['enum'])) {
        $row['values'] = $this->enumValues($spec);
      } elseif (isset($spec['values'])) {
        $row['values'] = array_values((array) $spec['values']);
      }
      foreach (['min', 'max'] as $k) {
        if (isset($spec[$k])) {
          $row[$k] = $spec[$k];
        }
      }
      foreach (['default', 'example', 'help'] as $k) {
        if (isset($spec[$k])) {
          $row[$k] = $spec[$k];
        }
      }
      if (isset($spec['source'])) {
        $row['source'] = $spec['source'];
      }
      if (isset($spec['label'])) {
        $row['label'] = $this->og->lang->get((string) $spec['label']);
      }
      $out[] = $row;
    }
    return $out;
  }
}

