<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class AnonymizeHandler implements OgAware {
  use OgAwareTrait;

  private const STATE  = 'analytics/anonymize.json';
  private const CHUNK  = 2000;
  private const BUDGET = 8;

  public function start(): void {
    $this->og->file->disk('storage')->putJson(self::STATE, ['cursor' => 0, 'geo' => false, 'done' => false, 'started_at' => time()]);
  }

  public function forget(): void {
    $this->og->file->disk('storage')->delete(self::STATE);
  }

  public function run(bool $force = false): array {
    if (!$this->og->helper('analytics:settings')->get('anonymize_ip')) {
      return ['done' => true];
    }
    $disk  = $this->og->file->disk('storage');
    $state = (array) $disk->json(self::STATE, []);
    if (!$state) {
      $this->start();
      $state = (array) $disk->json(self::STATE, []);
    }
    if (!$state || !empty($state['done'])) {
      return ['done' => true];
    }
    $began = microtime(true);
    $t     = fn (string $name) => $this->og->db->prefixFor('app') . $name;

    if (empty($state['geo'])) {
      $this->og->db->raw("UPDATE {$t('geolocations')} SET ip_hash = MD5(CONCAT(id, '|', RAND()))");
      $state['geo'] = true;
    }

    require_once $this->og->appDir('extensions/analytics/lib/Collector.php');
    $updated = 0;
    $done    = false;
    while (microtime(true) - $began < self::BUDGET) {
      $rows = $this->og->db->raw(
        "SELECT id, ip FROM {$t('sessions')} WHERE id > ? ORDER BY id LIMIT " . self::CHUNK,
        [(int) $state['cursor']]
      );
      $case  = [];
      $binds = [];
      $ids   = [];
      foreach ($rows as $r) {
        $ip   = (string) $r['ip'];
        $anon = \OnlygrowAnalytics\App\Analytics\Lib\Collector::anonymizeIp($ip);
        if ($ip !== '' && $anon !== $ip) {
          $case[] = 'WHEN ? THEN ?';
          array_push($binds, (int) $r['id'], $anon);
          $ids[] = (int) $r['id'];
        }
      }
      if ($ids) {
        $this->og->db->raw(
          "UPDATE {$t('sessions')} SET ip = CASE id " . implode(' ', $case) . ' END WHERE id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')',
          array_merge($binds, $ids)
        );
        $updated += count($ids);
      }
      if ($rows) {
        $state['cursor'] = (int) end($rows)['id'];
      }
      if (count($rows) < self::CHUNK) {
        $done = true;
        break;
      }
    }
    $state['done'] = $done;
    $disk->putJson(self::STATE, $state);
    if ($done) {
      $this->og->log->info('IPs guardadas anonimizadas', ['cursor' => $state['cursor']], ['module' => 'analytics-anonymize']);
    }
    return ['done' => $done, 'pending' => $done ? 0 : 1, 'updated' => $updated];
  }
}

