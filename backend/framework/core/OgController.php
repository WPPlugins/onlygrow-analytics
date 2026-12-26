<?php

defined('ABSPATH') || exit;

abstract class OgController implements OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework'];

  protected static string $model = '';

  protected static string $ability = '';

  private const ABILITY_ACTIONS = [
    'list' => 'view', 'show' => 'view', 'delete' => 'delete', 'restore' => 'delete', 'destroy' => 'delete',
  ];

  public function abilityGate(string $method, array $params): ?OgResponse {
    if (static::$ability === '') {
      return null;
    }
    $action = $method === 'store' ? ($params !== [] ? 'edit' : 'create') : (self::ABILITY_ACTIONS[$method] ?? null);
    if ($action === null) {
      return null;
    }
    $ability = static::$ability . '.' . $action;
    if ($this->og->guard->allows($ability)) {
      return null;
    }
    $this->og->log->warning('permiso denegado', [
      'ability' => $ability, 'user_id' => $this->og->auth->id(), 'method' => $method,
    ], ['layer' => 'framework', 'module' => 'guard']);
    return OgResponse::json([
      'error' => 'forbidden', 'message' => $this->og->lang->get('middleware.forbidden'), 'ability' => $ability,
    ], 403);
  }

  protected static array $fillable = [];

  protected static array $required = [];

  protected static array $unique = [];

  protected static array $hidden = [];

  protected static array $hiddenConfig = [];

  protected static array $searchable = [];

  protected static array $filterable = [];

  protected static array $describe = [];

  protected static string $about = '';

  protected static array $constraints = [];

  protected static array $workflow = [];

  protected static array $routes = [];

  protected static array $explain = [];

  protected static bool $timestamps = true;

  private ?string $modelClass = null;

  public static function declaration(): array {
    return [
      'model'       => static::$model,
      'about'       => static::$about,
      'ability'     => static::$ability,
      'describe'    => static::$describe,
      'constraints' => static::$constraints,
      'workflow'    => static::$workflow,
      'routes'      => static::$routes,
      'explain'     => static::$explain,
      'required' => static::$required,
      'fillable' => static::$fillable,
      'unique'   => static::$unique,
      'hidden'   => static::$hidden,
      'searchable' => static::searchFields(),
      'filterable' => static::filterFields(),
    ];
  }

  protected function model(): string {
    if (static::$model === '') {
      throw new RuntimeException(
        static::class . ' no declara $model. Declara `protected static string $model` '
        . "o usa og()->loadModel('...') explícito."
      );
    }
    return $this->modelClass ??= $this->og->loadModel(static::$model);
  }

  public function list(OgRequest $req): array {
    $M = $this->model();
    $trashed = $M::usesSoftDeletes() ? (string) $req->query('trashed', '') : '';
    $q = match ($trashed) {
      'only'  => $M::onlyTrashed(),
      'with'  => $M::withTrashed(),
      default => $M::query(),
    };
    if (static::$hidden) {
      $q = $q->omit(...static::$hidden);
    }
    $q = $this->selectFields($q, $M, $req);

    $q = $this->filterList($q, $req);
    $q = $this->searchList($q, $req);
    $q = $this->scopeList($q, $req);

    $sort  = (string) $req->query('sort', 'id');
    $order = strtoupper((string) $req->query('order', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
    $q = $q->orderBy($sort, $order);

    $page = $q->paginate((int) $req->query('page', 1), (int) $req->query('per_page', 50));
    return [
      $this->listKey()  => array_map(fn($r) => $this->mask($M::applyFound($r)), $page['data']),
      'total'           => $page['total'],
      'per_page'        => $page['per_page'],
      'current_page'    => $page['current_page'],
      'last_page'       => $page['last_page'],
    ];
  }

  public function show(OgRequest $req, string $id): OgResponse|array {
    $row = $this->present((int) $id);
    return $row ? [$this->itemKey() => $row] : $this->notFound();
  }

  public function store(OgRequest $req, ?string $id = null): OgResponse {
    $M       = $this->model();
    $update  = $id !== null;

    if ($update && !$M::find((int) $id)) {
      return $this->notFound();
    }

    if ($deny = $this->denyBlindRemoteWrite($req)) {
      return $deny;
    }

    $input = $this->storeInput($req);
    if (static::$fillable) {
      $input = array_intersect_key($input, array_flip(static::$fillable));
    }

    $input = $this->unmask($input, $update ? (int) $id : null);

    $pipe = $this->og->pipe->from($input);
    $pipe = $update
      ? $pipe->check($input !== [], $this->og->lang->get('validation.no_changes'))
      : $pipe->require(...static::$required);

    $pipe = $this->rules($pipe, $update ? (int) $id : null);

    foreach (static::$unique as $field) {
      $pipe = $pipe->unique($field, $M::table(), exceptId: $update ? (int) $id : null, scope: $M::scope());
    }
    if (static::$timestamps) {
      $pipe = $pipe->set($update ? 'updated_at' : 'created_at', $this->og->date->toMysql());
    }

    if ($preview = $this->previewIfDryRun($req, $pipe, $update, $id)) {
      return $preview;
    }

    return $pipe
      ->save(fn($data) => $M::save($data, $update ? (int) $id : null))
      ->respond(function ($result) use ($update, $id) {
        $rowId = $update ? (int) $id : (int) $result;
        $this->og->log->info($update ? 'recurso actualizado' : 'recurso creado',
          ['model' => static::$model, 'id' => $rowId], ['module' => static::$model ?: 'controller'] + self::LOG);
        return $update
          ? [$this->itemKey() => $this->present($rowId), 'updated' => $result]
          : OgResponse::json([$this->itemKey() => $this->present($rowId)], 201);
      });
  }

  public function delete(OgRequest $req, string $id): OgResponse|array {
    if ($p = $this->previewDestructive($req, 'delete', $id)) { return $p; }
    $M = $this->model();
    if (!$M::find((int) $id)) {
      return $this->notFound();
    }
    $M::delete((int) $id);
    $this->og->log->info('recurso eliminado',
      ['model' => static::$model, 'id' => (int) $id], ['module' => static::$model ?: 'controller'] + self::LOG);
    return ['ok' => true, 'deleted' => (int) $id];
  }

  public function restore(OgRequest $req, string $id): OgResponse|array {
    if ($p = $this->previewDestructive($req, 'restore', $id)) { return $p; }
    $M = $this->model();
    if (!$M::usesSoftDeletes() || !$M::onlyTrashed()->find((int) $id, $M::primaryKey())) {
      return $this->notFound();
    }
    $M::restore((int) $id);
    $this->og->log->info('recurso restaurado',
      ['model' => static::$model, 'id' => (int) $id], ['module' => static::$model ?: 'controller'] + self::LOG);
    return ['ok' => true, 'restored' => (int) $id];
  }

  public function destroy(OgRequest $req, string $id): OgResponse|array {
    if ($p = $this->previewDestructive($req, 'destroy', $id)) { return $p; }
    $M = $this->model();
    if (!$M::usesSoftDeletes() || !$M::withTrashed()->find((int) $id, $M::primaryKey())) {
      return $this->notFound();
    }
    $M::destroy((int) $id);
    $this->og->log->info('recurso destruido (físico)',
      ['model' => static::$model, 'id' => (int) $id], ['module' => static::$model ?: 'controller'] + self::LOG);
    return ['ok' => true, 'destroyed' => (int) $id];
  }

  protected function rules(object $pipe, ?int $id): object {
    return static::$describe === []
      ? $pipe
      : $this->og->describe->apply($pipe, static::$describe, $id);
  }

  protected function scopeList(OgQuery $q, OgRequest $req): OgQuery {
    return $q;
  }

  protected function filterList(OgQuery $q, OgRequest $req): OgQuery {
    foreach (static::filterFields() as $field) {
      $val = $req->query($field);
      if ($val !== null && $val !== '') {
        $q = $q->where($field, $val);
      }
    }
    return $q;
  }

  public static function filterFields(): array {
    return array_values(array_diff(array_unique(array_merge(static::$fillable, static::$filterable)), static::$hidden));
  }

  protected function searchList(OgQuery $q, OgRequest $req): OgQuery {
    $texto  = trim((string) $req->query('search', ''));
    $campos = static::searchFields();
    if ($texto === '' || !$campos) {
      return $q;
    }
    return $q->where(function ($sub) use ($campos, $texto) {
      foreach ($campos as $i => $campo) {
        $sub = $i === 0 ? $sub->whereLike($campo, $texto) : $sub->orWhereLike($campo, $texto);
      }
      return $sub;
    });
  }

  public static function searchFields(): array {
    if (static::$searchable) {
      return array_values(array_diff(static::$searchable, static::$hidden));
    }
    $texto = ['string', 'text', 'email', 'url', 'phone'];
    $out   = [];
    foreach (static::$describe as $campo => $spec) {
      if (!str_contains((string) $campo, '.')
        && in_array((string) (($spec['type'] ?? 'string')), $texto, true)
        && !in_array($campo, static::$hidden, true)) {
        $out[] = (string) $campo;
      }
    }
    return $out;
  }

  protected function selectFields(OgQuery $q, string $M, OgRequest $req): OgQuery {
    $raw = trim((string) $req->query('fields', ''));
    if ($raw === '') {
      return $q;
    }
    $allowed = array_diff($M::query()->tableColumns(), static::$hidden);
    $cols    = [];

    foreach ($this->splitTopLevel($raw) as $item) {
      if ($item !== '' && $item[0] === '('
          && preg_match('/^\(\s*(.+?)\s*\)\s+as\s+([A-Za-z0-9_]+)\s*$/i', $item, $m)) {
        $parts = [];
        foreach (explode(',', $m[1]) as $col) {
          $col = trim($col);
          if (in_array($col, $allowed, true)) {
            $parts[] = "`{$col}`";
          }
        }
        if ($parts !== []) {
          $q = $q->selectRaw("CONCAT_WS(' ', " . implode(', ', $parts) . ") AS `{$m[2]}`");
        }
        continue;
      }
      if (preg_match('/^([A-Za-z0-9_]+)\s+as\s+([A-Za-z0-9_]+)$/i', $item, $m)
          && in_array($m[1], $allowed, true)) {
        $q = $q->selectRaw("`{$m[1]}` AS `{$m[2]}`");
        continue;
      }
      if (in_array($item, $allowed, true)) {
        $cols[] = $item;
      }
    }

    return $cols !== [] ? $q->select(...$cols) : $q;
  }

  private function splitTopLevel(string $raw): array {
    $items = [];
    $buf   = '';
    $depth = 0;
    foreach (str_split($raw) as $ch) {
      if ($ch === '(') { $depth++; $buf .= $ch; }
      elseif ($ch === ')') { $depth = max(0, $depth - 1); $buf .= $ch; }
      elseif ($ch === ',' && $depth === 0) { $items[] = trim($buf); $buf = ''; }
      else { $buf .= $ch; }
    }
    if (trim($buf) !== '') { $items[] = trim($buf); }
    return $items;
  }

  protected function present(int $id): ?array {
    $M   = $this->model();
    $q   = static::$hidden ? $M::query()->omit(...static::$hidden) : $M::query();
    $row = $q->find((int) $id, $M::primaryKey());
    return $row !== null ? $this->mask($M::applyFound($row)) : null;
  }

  private const MASK_HEAD = 6;
  private const MASK_TAIL = 5;

  protected function mask(?array $row): ?array {
    if (!$row || !static::$hiddenConfig) {
      return $row;
    }

    foreach (static::$hiddenConfig as $path) {
      [$col, $key] = array_pad(explode('.', (string) $path, 2), 2, null);

      if ($key === null || !isset($row[$col][$key]) || !is_string($row[$col][$key])) {
        continue;
      }
      $row[$col][$key] = self::maskValue($row[$col][$key]);
    }

    return $row;
  }

  protected function unmask(array $input, ?int $id): array {
    if (!static::$hiddenConfig || $id === null) {
      return $input;
    }

    $current = null;

    foreach (static::$hiddenConfig as $path) {
      [$col, $key] = array_pad(explode('.', (string) $path, 2), 2, null);

      if ($key === null || !isset($input[$col][$key]) || !is_string($input[$col][$key])) {
        continue;
      }

      $current ??= $this->model()::find($id) ?: [];
      $real      = $current[$col][$key] ?? null;

      if (is_string($real) && $real !== '' && $input[$col][$key] === self::maskValue($real)) {
        $input[$col][$key] = $real;
      }
    }

    return $input;
  }

  private static function maskValue(string $value): string {
    if ($value === '') {
      return $value;
    }
    if (mb_strlen($value) < (self::MASK_HEAD + self::MASK_TAIL) * 2) {
      return '••••••';
    }
    return mb_substr($value, 0, self::MASK_HEAD) . '…' . mb_substr($value, -self::MASK_TAIL);
  }

  protected function notFound(): OgResponse {
    return OgResponse::json(['error' => 'not_found', 'message' => $this->og->lang->get('core.not_found')], 404);
  }

  private const PREVIEW_TTL = 600;

  protected function remoteEnv(): string {
    return (string) ($this->og->cache->ram()->get('og.remote_env') ?? '');
  }

  protected function denyBlindRemoteWrite(OgRequest $req): ?OgResponse {
    $env = $this->remoteEnv();
    if ($env === '') {
      return null;
    }
    $raw = $req->input() ?? [];
    if (!empty($raw['preview_token'])
        || $req->query('dry_run') !== null || !empty($raw['dry_run'])) {
      return null;
    }

    return OgResponse::json([
      'error'   => 'preview_requerido',
      'env'     => $env,
      'message' => "Estás operando contra '{$env}' (datos REALES). Ahí no se escribe sin ver "
                 . 'antes qué va a pasar: manda dry_run y confirma con el preview_token.',
    ], 428);
  }

  protected function storeInput(OgRequest $req): array {
    $raw   = $req->input() ?? [];
    $token = (string) ($raw['preview_token'] ?? '');
    if ($token === '') {
      return $raw;
    }

    $saved = $this->og->cache->get("ai.preview.{$token}");
    if (!is_array($saved)) {
      return [];
    }
    if ((int) ($saved['user'] ?? 0) !== (int) $this->og->auth->id()
        || (string) ($saved['resource'] ?? '') !== $this->resourceName()) {
      return [];
    }

    $this->og->cache->forget("ai.preview.{$token}");
    return (array) ($saved['input'] ?? []);
  }

  protected function previewIfDryRun(OgRequest $req, object $pipe, bool $update, ?string $id): ?OgResponse {
    $raw = $req->input() ?? [];
    $on  = $req->query('dry_run') !== null || !empty($raw['dry_run']);
    if (!$on) {
      return null;
    }
    if ($pipe->failed()) {
      return null;
    }

    $token = 'pv_' . bin2hex(random_bytes(16));
    $this->og->cache->set("ai.preview.{$token}", [
      'user'     => (int) $this->og->auth->id(),
      'resource' => $this->resourceName(),
      'id'       => $id !== null ? (int) $id : null,
      'input'    => array_diff_key($raw, array_flip(['dry_run', 'preview_token'])),
    ], self::PREVIEW_TTL);

    $preview = $pipe->get();

    if ($update && $id !== null) {
      $current = $this->model()::find((int) $id);
      if ($current) {
        $preview = $preview + array_diff_key($current, array_flip(['id']));
      }
    }

    foreach (static::$hidden as $h) {
      if (array_key_exists($h, $preview)) {
        $preview[$h] = '••••••';
      }
    }
    $preview = $this->mask($preview);

    $env = $this->remoteEnv();

    return OgResponse::json(array_filter([
      'valid'         => true,
      'env'           => $env ?: null,
      'warning'       => $env ? "Esto escribirá en {$env}: datos REALES." : null,
      'operation'     => $update ? 'update' : 'create',
      'resource'      => $this->resourceName(),
      'preview'       => $preview,
      'means'         => $this->previewMeans($preview) ?: null,
      'preview_token' => $token,
      'expires_in'    => self::PREVIEW_TTL,
      'confirm'       => 'Reenvía la misma petición con {"preview_token": "…"} y sin dry_run.',
    ], fn ($v) => $v !== null));
  }

  protected function previewMeans(array $preview): array {
    return [];
  }

  protected function previewDestructive(OgRequest $req, string $op, string $id): ?OgResponse {
    $raw = $req->input() ?? [];
    if ($req->query('dry_run') === null && empty($raw['dry_run'])) {
      return null;
    }
    $M   = $this->model();
    $row = $M::usesSoftDeletes()
      ? $M::withTrashed()->find((int) $id, $M::primaryKey())
      : $M::find((int) $id);

    $env = $this->remoteEnv();

    return OgResponse::json(array_filter([
      'valid'     => $row !== null,
      'env'       => $env ?: null,
      'warning'   => $env ? "Borrado sobre {$env}: datos REALES." : null,
      'operation' => $op,
      'resource'  => $this->resourceName(),
      'target'    => $row !== null ? ['id' => (int) $id] + array_diff_key($row, array_flip(static::$hidden)) : null,
      'message'   => $row !== null
        ? "Simulación: NO se ejecutó. {$op} sobre {$this->resourceName()} #{$id}."
        : "No existe {$this->resourceName()} #{$id}.",
    ], fn ($v) => $v !== null), $row !== null ? 200 : 404);
  }

  protected function resourceName(): string {
    $pos = strrpos(static::$model, ':');
    return $pos !== false ? substr(static::$model, $pos + 1) : static::$model;
  }

  protected function itemKey(): string {
    return static::$model !== '' ? $this->resourceName() : 'data';
  }

  protected function listKey(): string {
    return static::$model !== '' ? $this->resourceName() . 's' : 'data';
  }
}

