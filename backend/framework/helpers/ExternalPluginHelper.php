<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class ExternalPluginHelper implements OgAware {
  use OgAwareTrait;

  private const ROLES = [
    'cache:purger' => ['file' => 'external/CachePurger.php', 'class' => External\CachePurger::class],
    'js:optimizer' => ['file' => 'external/JsOptimizer.php', 'class' => External\JsOptimizer::class],
  ];

  private array $made = [];

  public function __invoke(string $category, string $role): object {
    $key = $category . ':' . $role;
    if (!isset(self::ROLES[$key])) {
      throw new \InvalidArgumentException("externalPlugin: no existe el papel '{$key}'."); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- developer error, never shown as HTML.
    }
    if (!isset($this->made[$key])) {
      require_once __DIR__ . '/' . self::ROLES[$key]['file'];
      $class = self::ROLES[$key]['class'];
      $this->made[$key] = new $class($this->og);
    }
    return $this->made[$key];
  }
}

