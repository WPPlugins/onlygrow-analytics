<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use Og;
use OgResponse;
use OgAware;
use OgAwareTrait;

final class PipeHelper implements OgAware {
  use OgAwareTrait;

  public function from(array $data): Pipeline {
    return new Pipeline($data, $this->og);
  }
}

final class Pipeline {

  private array $errors = [];
  private mixed $result = null;
  private bool $saved = false;

  public function __construct(
    private array $data,
    private readonly ?Og $og = null,
  ) {}

  public function require(string ...$fields): self {
    foreach ($fields as $f) {
      $v = $this->data[$f] ?? null;
      if ($v === null || $v === '' || (is_string($v) && trim($v) === '')) {
        $this->errors[] = $this->lang('validation.required', ['field' => $f]);
      }
    }
    return $this;
  }

  public function validate(string $field, callable $test, string $message): self {
    if (array_key_exists($field, $this->data) && !$test($this->data[$field])) {
      $this->errors[] = $message;
    }
    return $this;
  }

  public function check(bool $condition, string $message): self {
    if (!$condition) {
      $this->errors[] = $message;
    }
    return $this;
  }

  public function unique(string $field, string $table, ?int $exceptId = null, ?string $message = null, string $key = 'id', ?string $scope = null): self {
    if ($this->failed() || $this->og === null || !array_key_exists($field, $this->data)) {
      return $this;
    }
    $value = $this->data[$field];
    if ($value === null || $value === '') {
      return $this;
    }
    if (!$this->og->validation->unique($field, $table, $value, $exceptId, $key, $scope)) {
      $this->errors[] = $message ?? $this->lang('validation.unique', ['field' => $field]);
    }
    return $this;
  }

  public function existsIn(string $field, string $table, string $refColumn = 'id', ?string $message = null): self {
    if ($this->failed() || $this->og === null || !array_key_exists($field, $this->data)) {
      return $this;
    }
    if (!$this->og->validation->exists($refColumn, $table, $this->data[$field])) {
      $this->errors[] = $message ?? $this->lang('validation.exists', ['field' => $field]);
    }
    return $this;
  }

  private function lang(string $key, array $replace = []): string {
    return $this->og !== null ? $this->og->lang->get($key, $replace) : $key;
  }

  public function map(string $field, callable $fn): self {
    if (!$this->failed() && array_key_exists($field, $this->data)) {
      $this->data[$field] = $fn($this->data[$field]);
    }
    return $this;
  }

  public function mapAll(callable $fn): self {
    if (!$this->failed()) {
      $this->data = $fn($this->data);
    }
    return $this;
  }

  public function set(string $field, mixed $value): self {
    if (!$this->failed()) {
      $this->data[$field] = $value;
    }
    return $this;
  }

  public function defaults(array $defaults): self {
    if (!$this->failed()) {
      $this->data = array_merge($defaults, $this->data);
    }
    return $this;
  }

  public function only(string ...$fields): self {
    if (!$this->failed()) {
      $this->data = array_intersect_key($this->data, array_flip($fields));
    }
    return $this;
  }

  public function tap(callable $fn): self {
    if (!$this->failed()) {
      $fn($this->data);
    }
    return $this;
  }

  public function save(callable $fn): self {
    if (!$this->failed()) {
      $this->result = $fn($this->data);
      $this->saved = true;
    }
    return $this;
  }

  public function failed(): bool { return $this->errors !== []; }
  public function errors(): array { return $this->errors; }

  public function get(): array { return $this->data; }

  public function result(): mixed { return $this->result; }

  public function respond(callable $onSuccess, int $errorStatus = 422): OgResponse {
    if ($this->failed()) {
      return OgResponse::json(['error' => 'validation', 'errors' => $this->errors], $errorStatus);
    }
    return OgResponse::from($onSuccess($this->saved ? $this->result : $this->data));
  }
}

