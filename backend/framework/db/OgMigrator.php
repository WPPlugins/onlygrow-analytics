<?php

defined('ABSPATH') || exit;

final class OgMigrator {

  private const SHARED = 'shared';

  private string $prefix;
  private string $table;
  private OgDb $db;

  public function __construct(
    private readonly Og $og,
    ?OgDb $db = null,
  ) {
    $this->db     = $db ?? $og->db();
    $this->prefix = $this->db->config()['prefix'];
    $this->table  = $this->prefix . 'migrations';
  }

  public function run(): array {
    $files = $this->files();
    $this->ensureTable();
    $done = $this->executed();

    $ran = [];
    foreach ($files as $key => $mig) {
      if (in_array($mig['owner'] . '|' . $key, $done, true)) {
        continue;
      }
      $sql = require $mig['file'];
      $prefix = $this->db->prefixFor($mig['scope']);
      foreach ((array) $sql as $statement) {
        $this->db->raw(str_replace('{prefix}', $prefix, $statement));
      }
      $this->db->raw(
        "INSERT INTO {$this->table} (plugin, migration, ran_at) VALUES (?, ?, ?)",
        [$mig['owner'], $key, gmdate('Y-m-d H:i:s')]
      );
      $ran[] = $key;
    }

    return ['executed' => count($ran), 'ran' => $ran, 'pending' => 0];
  }

  public function status(): array {
    $this->ensureTable();
    $done = $this->executed();
    $ran  = [];
    $pend = [];

    foreach ($this->files() as $key => $mig) {
      if (in_array($mig['owner'] . '|' . $key, $done, true)) {
        $ran[] = $key;
      } else {
        $pend[] = $key;
      }
    }

    return ['ran' => $ran, 'pending' => $pend];
  }

  private function files(): array {
    $map = [];
    $slug = $this->og->slug();

    $dirs = [
      [Og::framework('migrations'),          null,  self::SHARED],
      [$this->og->middleDir('migrations'),   null,  self::SHARED],
      [$this->og->appDir('migrations'),      'app', $slug],
    ];
    foreach ($this->og->activeExtensions() as $ext) {
      $dirs[] = [$this->og->appDir("extensions/{$ext}/migrations"), 'app', $slug];
    }

    foreach ($dirs as [$dir, $scope, $owner]) {
      foreach (glob($dir . '/*/*.php') ?: [] as $file) {
        $norm  = str_replace('\\', '/', $file);
        $parts = explode('/', $norm);
        $key   = $parts[count($parts) - 2] . '/' . pathinfo($norm, PATHINFO_FILENAME);
        $map[$key] = ['file' => $file, 'scope' => $scope, 'owner' => $owner];
      }
    }
    ksort($map);
    return $map;
  }

  private function executed(): array {
    $rows = $this->db->raw(
      "SELECT plugin, migration FROM {$this->table} WHERE plugin IN (?, ?)",
      [self::SHARED, $this->og->slug()]
    );
    return array_map(static fn(array $r): string => $r['plugin'] . '|' . $r['migration'], $rows);
  }

  private function ensureTable(): void {
    $this->db->raw("
      CREATE TABLE IF NOT EXISTS {$this->table} (
        id        INT AUTO_INCREMENT PRIMARY KEY,
        plugin    VARCHAR(64)  NOT NULL,
        migration VARCHAR(255) NOT NULL,
        ran_at    DATETIME NOT NULL,
        UNIQUE KEY uq_migrations_plugin_migration (plugin, migration)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $this->upgradeTable();
  }

  private function upgradeTable(): void {
    $cols = $this->db->raw("SHOW COLUMNS FROM {$this->table} LIKE 'plugin'");
    if ($cols) {
      return;
    }

    $this->db->raw("ALTER TABLE {$this->table} ADD COLUMN plugin VARCHAR(64) NOT NULL DEFAULT '' AFTER id");
    foreach ($this->db->raw("SHOW INDEX FROM {$this->table} WHERE Column_name = 'migration' AND Non_unique = 0") as $idx) {
      $this->db->raw("ALTER TABLE {$this->table} DROP INDEX `{$idx['Key_name']}`");
    }

    foreach ($this->files() as $key => $mig) {
      $this->db->raw(
        "UPDATE {$this->table} SET plugin = ? WHERE migration = ? AND plugin = ''",
        [$mig['owner'], $key]
      );
    }
    $this->db->raw("UPDATE {$this->table} SET plugin = ? WHERE plugin = ''", [self::SHARED]);

    $this->db->raw("ALTER TABLE {$this->table} ADD UNIQUE KEY uq_migrations_plugin_migration (plugin, migration)");

    $this->og->log->info('Tabla de migraciones actualizada: columna `plugin` añadida y backfilleada', [
      'table' => $this->table,
    ], ['layer' => 'framework', 'module' => 'migrator']);
  }
}

