<?php

defined('ABSPATH') || exit;

final class OgResolver {

  private const FRAMEWORK_NS = 'OnlyGrow';

  private const MIDDLE_NS = 'OnlyGrow\\Middle';

  private const TYPES = [
    'helper'     => ['dir' => 'helpers',     'suffix' => 'Helper'],
    'service'    => ['dir' => 'services',    'suffix' => 'Service'],
    'handler'    => ['dir' => 'handlers',    'suffix' => 'Handler'],
    'controller' => ['dir' => 'controllers', 'suffix' => 'Controller'],
    'middleware' => ['dir' => 'middleware',  'suffix' => 'Middleware'],
    'model'      => ['dir' => 'models',      'suffix' => 'Model'],
  ];

  public function __construct(
    private readonly Og $og,
  ) {}

  public static function types(): array {
    return array_keys(self::TYPES);
  }

  public function resolve(string $type, string $name, ?string $only = null): string {
    $hit = $this->locate($type, $name, $only);
    if (isset($hit['miss'])) {
      throw new RuntimeException($hit['miss']); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }

    require_once $hit['file'];

    if (!class_exists($hit['fqcn'], false)) {
      throw new RuntimeException(
        "{$hit['file']} existe pero no declara {$hit['fqcn']}. " . // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
        'Revisa el `namespace` del archivo: debe coincidir con su capa y subcarpeta.'
      );
    }

    return $hit['fqcn'];
  }

  public function exists(string $type, string $name, ?string $only = null): bool {
    return !isset($this->locate($type, $name, $only)['miss']);
  }

  private function locate(string $type, string $name, ?string $only): array {
    $spec = self::TYPES[$type]
      ?? throw new InvalidArgumentException(
        "Tipo desconocido: '{$type}'. Válidos: " . implode(', ', self::types()) . '.' // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
      );

    $extension = null;
    if (str_contains($name, ':')) {
      [$extRaw, $name] = explode(':', $name, 2);
      $extension = $this->sanitize($extRaw, 'extension');
      if (!in_array($extension, $this->og->activeExtensions(), true)) {
        throw new RuntimeException(
          "La extensión '{$extension}' no está activa o no existe (al resolver '{$type}:{$name}'). " . // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
          'Actívala en app/extensions.php.'
        );
      }
    }

    $name = $this->sanitize($name, $type);

    if ($type === 'model') {
      require_once Og::framework('db/OgModel.php');
    }
    if ($type === 'controller') {
      require_once Og::framework('core/OgController.php');
      require_once Og::framework('core/OwnedController.php');
    }

    $parts = explode('/', $name);
    $base  = self::studly(array_pop($parts));
    $sub   = array_map([self::class, 'studly'], $parts);

    $className = $base . $spec['suffix'];
    $subPath   = $sub ? implode('/', $sub) . '/' : '';
    $subNs     = $sub ? implode('\\', $sub) . '\\' : '';
    $typeNs    = ucfirst($spec['dir']);

    if ($extension !== null) {
      $root   = $this->og->ns();
      $layers = ['extension' => [
        $this->og->appDir("extensions/{$extension}"),
        "{$root}\\App\\" . self::studly($extension),
      ]];
    } else {
      $layers = $this->layers();
      if ($only !== null) {
        $layers = isset($layers[$only])
          ? [$only => $layers[$only]]
          : throw new InvalidArgumentException("Capa desconocida: '{$only}'. Válidas: app, middle, framework."); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
      }
    }

    foreach ($layers as [$dir, $namespace]) {
      $file = "{$dir}/{$spec['dir']}/{$subPath}{$className}.php";

      if (!is_file($file)) {
        continue;
      }

      return ['file' => $file, 'fqcn' => "{$namespace}\\{$typeNs}\\{$subNs}{$className}"];
    }

    $where = match (true) {
      $extension !== null => "la extensión '{$extension}'",
      $only !== null      => "la capa '{$only}'",
      default             => 'app, middle ni framework',
    };
    return ['miss' =>
      "No se encontró el {$type} '{$name}' para el plugin '{$this->og->slug()}'. " .
      "Buscado como {$spec['dir']}/{$subPath}{$className}.php en {$where}."
    ];
  }

  private function layers(): array {
    $root = $this->og->ns();

    return [
      'app'       => [$this->og->appDir(),    "{$root}\\App"],
      'middle'    => [$this->og->middleDir(), self::MIDDLE_NS],
      'framework' => [Og::framework(),        self::FRAMEWORK_NS],
    ];
  }

  private function sanitize(string $name, string $type): string {
    $name = trim($name, '/');

    if (!preg_match('#^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$#', $name)) {
      throw new InvalidArgumentException(
        "Nombre de {$type} inválido: '{$name}'. " . // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
        'Solo letras, números, - y _, separados por / para subcarpetas.'
      );
    }

    return $name;
  }

  private static function studly(string $s): string {
    return str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $s)));
  }
}

