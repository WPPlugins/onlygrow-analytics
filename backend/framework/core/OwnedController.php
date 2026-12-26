<?php

defined('ABSPATH') || exit;

abstract class OwnedController extends OgController {

  protected static string $owner = 'user_id';

  protected static array $ownerUnique = [];

  protected static array $ownerUniqueMessages = [];

  public static function declaration(): array {
    return parent::declaration() + ['owner' => static::$owner, 'ownerUnique' => static::$ownerUnique];
  }

  public function list(OgRequest $req): array {
    $M       = $this->model();
    $trashed = $M::usesSoftDeletes() ? (string) $req->query('trashed', '') : '';
    $q = match ($trashed) {
      'only'  => $M::onlyTrashed(),
      'with'  => $M::withTrashed(),
      default => $M::query(),
    };
    $q = $q->where(static::$owner, $this->ownerId());
    if (static::$hidden) {
      $q = $q->omit(...static::$hidden);
    }
    $q = $this->selectFields($q, $M, $req);
    $q = $this->filterList($q, $req);
    $q = $this->searchList($q, $req);
    $q = $this->scopeList($q, $req);

    $sort  = (string) $req->query('sort', 'id');
    $order = strtoupper((string) $req->query('order', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
    $q     = $q->orderBy($sort, $order);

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
    $row = $this->mask($this->ownRow((int) $id));
    return $row ? [$this->itemKey() => $row] : $this->notFound();
  }

  public function store(OgRequest $req, ?string $id = null): OgResponse {
    $M      = $this->model();
    $owner  = $this->ownerId();
    $update = $id !== null;

    if ($update && !$M::withTrashed()->where($M::primaryKey(), (int) $id)->where(static::$owner, $owner)->first()) {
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
    if ($pipe->failed()) {
      return $pipe->respond(fn() => null);
    }

    $data = $pipe->get();

    $guard = $this->guard($data, $update);
    if ($guard !== null) {
      return $guard;
    }

    foreach (static::$ownerUnique as $unique) {
      $fields  = (array) $unique;
      $primary = (string) end($fields);
      $val     = $data[$primary] ?? null;
      if ($val === null || $val === '') {
        continue;
      }
      $q = $M::withTrashed()->where(static::$owner, $owner);
      foreach ($fields as $f) {
        $q = $q->where($f, $data[$f] ?? '');
      }
      $dupe = $q->first();
      if ($dupe && (int) $dupe[$M::primaryKey()] !== (int) $id) {
        return OgResponse::json([
          'error'   => ($this->resourceName() ?: 'resource') . '_exists',
          'message' => $this->og->lang->get(static::$ownerUniqueMessages[$primary] ?? 'validation.owner_unique', ['field' => $primary]),
          'id'      => (int) $dupe[$M::primaryKey()],
          'trashed' => ($dupe['deleted_at'] ?? null) !== null,
        ], 409);
      }
    }

    $pipe = $pipe->set(static::$owner, $owner);
    if (static::$timestamps) {
      $pipe = $pipe->set($update ? 'updated_at' : 'created_at', $this->og->date->toMysql());
    }

    if ($preview = $this->previewIfDryRun($req, $pipe, $update, $id)) {
      return $preview;
    }

    return $pipe
      ->save(fn($d) => $M::save($d, $update ? (int) $id : null))
      ->respond(function ($result) use ($update, $id, $owner) {
        $rowId = $update ? (int) $id : (int) $result;
        $this->og->log->info($update ? 'recurso actualizado' : 'recurso creado',
          ['model' => static::$model, 'id' => $rowId, 'owner' => $owner], ['module' => static::$model ?: 'controller']);
        return $update
          ? [$this->itemKey() => $this->mask($this->ownRow($rowId, true)), 'updated' => $result]
          : OgResponse::json([$this->itemKey() => $this->mask($this->ownRow($rowId, true))], 201);
      });
  }

  public function delete(OgRequest $req, string $id): OgResponse|array {
    if (!$this->ownRow((int) $id, true)) {
      return $this->notFound();
    }
    if ($p = $this->previewDestructive($req, 'delete', $id)) {
      return $p;
    }
    $this->model()::delete((int) $id);
    $this->og->log->info('recurso eliminado',
      ['model' => static::$model, 'id' => (int) $id], ['module' => static::$model ?: 'controller']);
    return ['ok' => true, 'deleted' => (int) $id];
  }

  public function restore(OgRequest $req, string $id): OgResponse|array {
    if ($p = $this->previewDestructive($req, 'restore', $id)) { return $p; }
    $M = $this->model();
    if (!$M::usesSoftDeletes()
        || !$M::onlyTrashed()->where($M::primaryKey(), (int) $id)->where(static::$owner, $this->ownerId())->first()) {
      return $this->notFound();
    }
    $M::restore((int) $id);
    $this->og->log->info('recurso restaurado',
      ['model' => static::$model, 'id' => (int) $id], ['module' => static::$model ?: 'controller']);
    return ['ok' => true, 'restored' => (int) $id];
  }

  public function destroy(OgRequest $req, string $id): OgResponse|array {
    if ($p = $this->previewDestructive($req, 'destroy', $id)) { return $p; }
    $M = $this->model();
    if (!$M::usesSoftDeletes()
        || !$M::withTrashed()->where($M::primaryKey(), (int) $id)->where(static::$owner, $this->ownerId())->first()) {
      return $this->notFound();
    }
    $M::destroy((int) $id);
    $this->og->log->info('recurso destruido (físico)',
      ['model' => static::$model, 'id' => (int) $id], ['module' => static::$model ?: 'controller']);
    return ['ok' => true, 'destroyed' => (int) $id];
  }

  protected function guard(array $data, bool $update): ?OgResponse {
    return null;
  }

  protected function ownerId(): int {
    return $this->og->auth->ownerId();
  }

  protected function ownRow(int $id, bool $withTrashed = false): ?array {
    $M   = $this->model();
    $q   = $withTrashed ? $M::withTrashed() : $M::query();
    $row = $q->where($M::primaryKey(), $id)->where(static::$owner, $this->ownerId())->first();
    return $row !== null ? $M::applyFound($row) : null;
  }
}

