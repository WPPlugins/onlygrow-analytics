<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;
use OnlygrowAnalytics\App\Analytics\Helpers\SettingsHelper;

final class DeviceListHandler implements OgAware {
  use OgAwareTrait;

  public const FILE  = 'analytics/detect/devices.json';
  public const FORMAT = 1;
  private const STATE = 'analytics/detect/state.json';
  private const MIN_BROWSERS = 200;
  private const MIN_OS       = 100;
  private const BATCH = 500;

  public function run(bool $force = false): array {
    $url = (string) $this->og->helper('analytics:settings')->get('device_source');
    if ($url === '') {
      return ['ok' => false, 'error' => 'sin device_source'];
    }
    $res   = $this->og->http->to($url)->withHeaders(['User-Agent' => SettingsHelper::downloadAgent()])->timeout(30)->retry(1)->get();
    $raw   = is_string($res['raw'] ?? null) ? $res['raw'] : (is_string($res['data'] ?? null) ? $res['data'] : '');
    if (str_starts_with($raw, "\x1f\x8b")) {
      $raw = (string) gzdecode($raw);
    }
    $list  = json_decode($raw, true);
    $state = ['checked_at' => time(), 'source' => $url] + $this->state();

    $error = !$res['success'] ? (string) ($res['error'] ?? 'HTTP ' . $res['status']) : $this->invalid($list);
    if ($error !== null) {
      $this->saveState(['error' => $error] + $state);
      $this->og->log->warning('dispositivos: no se pudo poner al día la lista', ['url' => $url, 'error' => $error], ['module' => 'analytics-detect']);
      return ['ok' => false, 'error' => $error];
    }

    $version = (string) $list['version'];
    $changed = ($state['version'] ?? '') !== $version || !$this->og->file->disk('storage')->exists(self::FILE);
    if ($changed) {
      $path = $this->og->storage(self::FILE);
      $this->og->file->ensureDir(dirname($path));
      if (!$this->og->file->write($path, (string) json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) {
        $this->saveState(['error' => 'no se puede escribir ' . self::FILE] + $state);
        return ['ok' => false, 'error' => 'write'];
      }
      $state['changed_at'] = time();
      $this->og->helper('analytics:device')->forget();
    }
    $this->saveState(['error' => null, 'version' => $version, 'browsers' => count($list['browsers']), 'os' => count($list['os'])] + $state);
    return ['ok' => true, 'version' => $version, 'changed' => $changed];
  }

  public function reclassify(): array {
    $device  = $this->og->helper('analytics:device');
    $version = $device->listVersion();
    if ($version === null) {
      return ['done' => 0, 'pending' => 0];
    }
    $t    = $this->og->db->prefixFor('app') . 'devices';
    $rows = $this->og->db->raw(
      "SELECT id, user_agent, user_agent_hash, hints, hints_hi FROM {$t} WHERE list_version IS NULL OR list_version <> ? LIMIT " . self::BATCH,
      [$version]
    );
    $resources = $this->og->load('handler', 'analytics:resource');
    foreach ($rows as $r) {
      $hx    = (string) ($r['hints_hi'] ?? '');
      $touch = $resources::deviceHash((string) $r['user_agent'], true, false, $hx) === $r['user_agent_hash'] ? 5 : 0;
      $d     = $device->detect((string) $r['user_agent'], $touch, (string) ($r['hints'] ?? ''), $hx);
      $this->og->db->raw(
        "UPDATE {$t} SET device_type = ?, brand = ?, model = ?, browser = ?, browser_version = ?, engine = ?, os = ?, os_version = ?, list_version = ? WHERE id = ?",
        [$d['type'], $d['brand'], $d['model'], $d['browser'], $d['browser_version'], $d['engine'], $d['os'], $d['os_version'], $version, (int) $r['id']]
      );
    }
    $left = (int) ($this->og->db->raw(
      "SELECT COUNT(*) AS n FROM {$t} WHERE list_version IS NULL OR list_version <> ?", [$version]
    )[0]['n'] ?? 0);
    return ['done' => count($rows), 'pending' => $left];
  }

  public function healthy(): bool {
    return $this->og->file->disk('storage')->exists(self::FILE) && empty($this->state()['error']);
  }

  public function pending(): bool {
    $version = $this->og->helper('analytics:device')->listVersion();
    if ($version === null) {
      return false;
    }
    $t = $this->og->db->prefixFor('app') . 'devices';
    return (bool) $this->og->db->raw("SELECT 1 FROM {$t} WHERE list_version IS NULL OR list_version <> ? LIMIT 1", [$version]);
  }

  public function info(): array {
    $state = $this->state();
    return [
      'version'    => $this->og->helper('analytics:device')->listVersion(),
      'auto'       => (string) $this->og->helper('analytics:settings')->get('device_source') !== '',
      'browsers'   => $state['browsers'] ?? null,
      'os'         => $state['os'] ?? null,
      'changed_at' => $state['changed_at'] ?? null,
      'checked_at' => $state['checked_at'] ?? null,
      'error'      => $state['error'] ?? null,
    ];
  }

  private function invalid(mixed $list): ?string {
    if (!is_array($list) || (int) ($list['v'] ?? 0) !== self::FORMAT || empty($list['version'])
      || !is_array($list['browsers'] ?? null) || !is_array($list['os'] ?? null) || !is_array($list['devices'] ?? null)) {
      return 'formato desconocido';
    }
    if (count($list['browsers']) < self::MIN_BROWSERS || count($list['os']) < self::MIN_OS) {
      return 'lista sospechosa: ' . count($list['browsers']) . ' navegadores, ' . count($list['os']) . ' sistemas';
    }
    $device = $this->og->helper('analytics:device');
    $bad    = 0;
    $total  = 0;
    $check  = static function (mixed $re) use ($device, &$bad, &$total): void {
      $total++;
      if (!is_string($re) || !$device->compiles($re)) {
        $bad++;
      }
    };
    foreach ($list['browsers'] as $b) {
      $check($b[0] ?? null);
    }
    foreach ($list['os'] as $o) {
      $check($o[0] ?? null);
      foreach ((array) ($o[3] ?? []) as $v) {
        $check($v[0] ?? null);
      }
    }
    foreach ($list['devices'] as $g) {
      if (!empty($g['require'])) {
        $check($g['require']);
      }
      foreach ((array) ($g['brands'] ?? []) as $b) {
        $check($b[0] ?? null);
        foreach ((array) ($b[3] ?? []) as $m) {
          $check($m[0] ?? null);
        }
      }
    }
    return $bad > $total * 0.01 ? "patrones que no compilan: {$bad} de {$total}" : null;
  }

  private function state(): array {
    return (array) $this->og->file->disk('storage')->json(self::STATE, []);
  }

  private function saveState(array $values): void {
    $this->og->file->disk('storage')->putJson(self::STATE, $values);
  }
}

