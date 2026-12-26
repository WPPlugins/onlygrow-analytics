<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;
use OnlygrowAnalytics\App\Analytics\Helpers\SettingsHelper;
use OnlygrowAnalytics\App\Analytics\Lib\MmdbReader;
use Throwable;

final class GeoHandler implements OgAware {
  use OgAwareTrait;

  public const DIR = 'analytics/geo';
  private const JOB = 'geo_job';
  private const STALE = 900;

  private MmdbReader|false|null $reader = null;
  private array $resolved = [];
  private array $countries = [];
  private ?string $baseTime = null;

  public function resolve(string $ip, string $cfCountry = ''): ?int {
    if (array_key_exists($ip, $this->resolved)) {
      return $this->resolved[$ip];
    }
    return $this->resolved[$ip] = $this->lookup($ip, $cfCountry);
  }

  public function country(?int $geoId): ?string {
    if (!$geoId) {
      return null;
    }
    if (!array_key_exists($geoId, $this->countries)) {
      $table = $this->og->db->prefixFor('app') . 'geolocations';
      $this->countries[$geoId] = $this->og->db->raw("SELECT country_code FROM {$table} WHERE id = ?", [$geoId])[0]['country_code'] ?? null;
    }
    return $this->countries[$geoId];
  }

  private function lookup(string $ip, string $cfCountry = ''): ?int {
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
      return null;
    }
    $table = $this->og->db->prefixFor('app') . 'geolocations';
    $hash  = md5($this->og->helper('analytics:settings')->storedIp($ip));

    try {
      $row = $this->og->db->raw("SELECT id, country_code, created_at FROM {$table} WHERE ip_hash = ?", [$hash]);
      if ($row) {
        $id = (int) $row[0]['id'];
        $base = $this->databaseTime();
        if ($base !== null && $row[0]['created_at'] < $base) {
          $fields = $this->fields($ip, $cfCountry);
          if ($fields) {
            $set = implode(', ', array_map(fn ($c) => "{$c} = ?", array_keys($fields)));
            $this->og->db->raw("UPDATE {$table} SET {$set}, created_at = ? WHERE id = ?",
              [...array_values($fields), $this->og->date->toMysql(), $id]);
            $this->countries[$id] = $fields['country_code'];
            return $id;
          }
        }
        $this->countries[$id] = $row[0]['country_code'];
        return $id;
      }

      $fields = $this->fields($ip, $cfCountry);
      if (!$fields) {
        return null;
      }
      $cols = implode(', ', array_keys($fields));
      $this->og->db->raw("
        INSERT INTO {$table} (ip_hash, {$cols}, created_at)
        VALUES (?, " . implode(', ', array_fill(0, count($fields), '?')) . ", ?)
        ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)
      ", [$hash, ...array_values($fields), $this->og->date->toMysql()]);
      $id = (int) $this->og->db->lastInsertId() ?: null;
      if ($id) {
        $this->countries[$id] = $fields['country_code'];
      }
      return $id;
    } catch (Throwable $e) {
      $this->og->log->warning('geo: no se pudo resolver la IP', ['error' => $e->getMessage()], ['module' => 'analytics-geo']);
      return null;
    }
  }

  private function fields(string $ip, string $cfCountry): array {
    $reader = $this->reader();
    $r      = $reader ? $reader->lookup($ip) : null;
    if ($r) {
      return [
        'continent_code'  => $r['continent']['code'] ?? null,
        'continent'       => $r['continent']['names']['en'] ?? null,
        'country_code'    => $r['country']['iso_code'] ?? null,
        'country'         => $r['country']['names']['en'] ?? null,
        'region_code'     => $r['subdivisions'][0]['iso_code'] ?? null,
        'region'          => $r['subdivisions'][0]['names']['en'] ?? null,
        'city'            => $r['city']['names']['en'] ?? null,
        'postal_code'     => $r['postal']['code'] ?? null,
        'latitude'        => $r['location']['latitude'] ?? null,
        'longitude'       => $r['location']['longitude'] ?? null,
        'accuracy_radius' => $r['location']['accuracy_radius'] ?? null,
        'timezone'        => $r['location']['time_zone'] ?? null,
        'source'          => $this->source(),
      ];
    }
    if ($cfCountry !== '') {
      return [
        'continent_code' => null, 'continent' => null, 'country_code' => $cfCountry, 'country' => null,
        'region_code' => null, 'region' => null, 'city' => null, 'postal_code' => null, 'latitude' => null,
        'longitude' => null, 'accuracy_radius' => null, 'timezone' => null, 'source' => 'cloudflare',
      ];
    }
    return [];
  }

  private function databaseTime(): ?string {
    if ($this->baseTime === null) {
      $path = $this->databasePath();
      $mt   = $path !== null ? @filemtime($path) : false;
      $this->baseTime = $mt ? $this->og->date->toMysql('@' . $mt) : '';
    }
    return $this->baseTime !== '' ? $this->baseTime : null;
  }

  public function run(bool $force = false): array {
    $template = (string) $this->og->helper('analytics:settings')->get('geo_source');
    $months   = str_contains($template, '{month}') ? [gmdate('Y-m'), substr($this->og->date->subMonths(gmdate('Y-m-01'), 1), 0, 7)] : [''];
    $dir      = $this->og->uploads(self::DIR);
    $this->protect($dir);

    @set_time_limit(600); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a 60 MB download that runs after the response, inside the batch cycle.
    $this->job('downloading');
    $error = 'sin intento';
    foreach ($months as $month) {
      $url = str_replace('{month}', $month, $template);
      $res = $this->og->http->to($url)->withHeaders(['User-Agent' => SettingsHelper::downloadAgent()])->timeout(300)->stream()->get();
      if (!$res['success'] || !is_resource($res['stream'])) {
        $error = "{$url}: " . ($res['error'] ?? 'HTTP ' . $res['status']);
        continue;
      }
      $result = $this->install($res['stream'], $dir, $url);
      if ($result['ok']) {
        $this->og->log->info('geo: base descargada', $result, ['module' => 'analytics-geo']);
        $this->job('ok');
        return $result;
      }
      $error = $result['error'];
    }
    $this->og->log->warning('geo: no se pudo descargar la base', ['error' => $error], ['module' => 'analytics-geo']);
    $this->job('failed', $error);
    return ['ok' => false, 'error' => $error];
  }

  public function status(): array {
    $path  = $this->databasePath();
    $job   = (array) $this->og->helper('analytics:state')->get(self::JOB, []);
    $state = (string) ($job['state'] ?? '');
    $error = isset($job['error']) ? (string) $job['error'] : null;
    if (in_array($state, ['queued', 'downloading'], true) && time() - (int) ($job['at'] ?? 0) > self::STALE) {
      [$state, $error] = ['failed', 'interrupted'];
    }
    if (!in_array($state, ['queued', 'downloading', 'failed'], true)) {
      $state = $path !== null ? 'ok' : 'missing';
    } elseif ($state === 'failed' && $path !== null) {
      $state = 'ok';
    }
    return ['installed' => $path !== null, 'state' => $state, 'error' => $error, 'at' => isset($job['at']) ? (int) $job['at'] : null,
      'updated_at' => $path !== null ? (filemtime($path) ?: null) : null];
  }

  public function request(): array {
    $this->job('queued');
    $this->og->handler('analytics:processor')->due('geo');
    return $this->status();
  }

  private function job(string $state, ?string $error = null): void {
    $this->og->helper('analytics:state')->set(self::JOB, array_filter(['state' => $state, 'at' => time(), 'error' => $error], fn ($v) => $v !== null));
  }

  private function install($stream, string $dir, string $url): array {
    $tmp  = $dir . '/dbip-city-lite.mmdb.tmp';
    $dest = $dir . '/dbip-city-lite.mmdb';
    if (str_ends_with(strtok($url, '?'), '.gz')) {
      stream_filter_append($stream, 'zlib.inflate', STREAM_FILTER_READ, ['window' => 31]);
    }
    $out = fopen($tmp, 'wb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streamed write of a ~130 MB file; WP_Filesystem would load it whole in memory.
    if (!$out) {
      fclose($stream); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the download stream.
      return ['ok' => false, 'error' => "no se puede escribir {$tmp}"];
    }
    $bytes = stream_copy_to_stream($stream, $out);
    fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- pairs the fopen above.
    fclose($stream); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the download stream.

    try {
      require_once $this->og->appDir('extensions/analytics/lib/MmdbReader.php');
      new MmdbReader($tmp);
    } catch (Throwable $e) {
      $this->og->file->delete($tmp);
      return ['ok' => false, 'error' => 'base inválida: ' . $e->getMessage()];
    }

    $this->og->file->move($tmp, $dest);
    foreach ($this->og->file->files($dir, '*.mmdb') as $old) {
      if ($old !== $dest) {
        $this->og->file->delete($old);
      }
    }
    $this->reader = null;
    return ['ok' => true, 'file' => basename($dest), 'bytes' => (int) $bytes, 'source' => $url];
  }

  private function protect(string $dir): void {
    $this->og->file->ensureDir($dir);
    if (!$this->og->file->exists($dir . '/.htaccess')) {
      $this->og->file->write($dir . '/.htaccess', "Require all denied\nDeny from all\n");
      $this->og->file->write($dir . '/index.php', "<?php\n// Silence is golden.\n");
    }
  }

  public function hasDatabase(): bool {
    return $this->databasePath() !== null;
  }

  public function databasePath(): ?string {
    $files = $this->og->file->files($this->og->uploads(self::DIR), '*.mmdb');
    return $files[0] ?? null;
  }

  private function reader(): ?MmdbReader {
    if ($this->reader === null) {
      $path = $this->databasePath();
      if ($path === null) {
        $this->reader = false;
      } else {
        require_once $this->og->appDir('extensions/analytics/lib/MmdbReader.php');
        $this->reader = new MmdbReader($path);
      }
    }
    return $this->reader ?: null;
  }

  private function source(): string {
    return str_starts_with(strtolower(basename((string) $this->databasePath())), 'dbip') ? 'dbip' : 'maxmind';
  }
}

