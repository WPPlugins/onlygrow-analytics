<?php

defined('ABSPATH') || exit;

final class OgSchema {

  private const SHORT = ['development' => 'dev', 'production' => 'prod', 'staging' => 'stage'];

  public static function dump(Og $og, $db = null, ?string $env = null): array {
    $db  = $db  ?? $og->db;
    $env = $env ?? Og::env();

    $tables = $db->raw(
      'SELECT TABLE_NAME, TABLE_COMMENT FROM INFORMATION_SCHEMA.TABLES
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ? ORDER BY TABLE_NAME',
      ['BASE TABLE']
    );

    $md  = "# Esquema de base de datos — {$env}\n\n";
    $md .= 'Generado: ' . gmdate('Y-m-d H:i:s') . ' · ' . count($tables) . " tablas · prefijo `"
         . $db->config()['prefix'] . "`\n\n";
    $md .= "> Foto automática de INFORMATION_SCHEMA (GET /_og/schema" . ($env === Og::env() ? '' : "?env={$env}") . "). **No editar a mano.**\n";
    $md .= "> Los cambios de estructura se hacen con migraciones en `app/migrations/`.\n\n";

    $md .= "**¿Buscas una sola cosa? Hay vías más baratas que leer esto entero:**\n\n";
    $md .= "| Vas a… | Pide |\n|---|---|\n";
    $md .= "| Crear o editar una fila | `GET /_og/ai/capabilities/{recurso}` — campos, obligatorios y valores válidos |\n";
    $md .= "| Ver UNA tabla | `GET /_og/db/{tabla}/fields` |\n";
    $md .= "| Escribir una migración, ver el conjunto, comparar dev↔prod | este archivo |\n\n";

    if (!$tables) {
      $md .= "_Sin tablas todavía. Corre las migraciones: GET /_og/migrate._\n";
    }

    foreach ($tables as $t) {
      $name    = $t['TABLE_NAME'];
      $comment = trim($t['TABLE_COMMENT'] ?? '');

      $md .= "## `{$name}`" . ($comment ? " — {$comment}" : '') . "\n\n";
      $md .= "| Columna | Tipo | Null | Clave | Default |\n|---|---|---|---|---|\n";

      $cols = $db->raw(
        'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY, COLUMN_DEFAULT, COLUMN_COMMENT
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
        [$name]
      );

      foreach ($cols as $c) {
        $null = $c['IS_NULLABLE'] === 'YES' ? 'NULL' : 'NOT NULL';
        $key  = match ($c['COLUMN_KEY']) { 'PRI' => 'PK', 'UNI' => 'UNIQUE', 'MUL' => 'idx', default => '—' };
        $def  = $c['COLUMN_DEFAULT'] ?? '—';
        $desc = trim($c['COLUMN_COMMENT'] ?? '');
        $md  .= "| `{$c['COLUMN_NAME']}` | {$c['COLUMN_TYPE']} | {$null} | {$key} | {$def} |"
              . ($desc ? " {$desc}" : '') . "\n";
      }
      $md .= "\n";
    }

    if (!Og::isDev()) {
      return ['file' => '', 'tables' => count($tables)];
    }

    $short = self::SHORT[$env] ?? $env;
    $file  = $og->dir("db/schema-{$short}.md");
    $dir   = dirname($file);
    if (!is_dir($dir)) {
      wp_mkdir_p($dir);
    }
    file_put_contents($file, $md);

    return ['file' => $file, 'tables' => count($tables)];
  }
}

