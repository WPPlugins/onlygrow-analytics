<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class InfoHandler implements OgAware {
  use OgAwareTrait;

  public function run(): array {
    return [
      'traffic'    => $this->traffic(),
      'database'   => $this->database(),
      'data'       => $this->data(),
      'processing' => $this->processing(),
      'setup'      => $this->setup(),
      'lists'      => $this->lists(),
      'privacy'    => $this->privacy(),
    ];
  }

  private function privacy(): array {
    $s = $this->og->helper('analytics:settings');
    return [
      ['privacy_ip', (bool) $s->get('anonymize_ip')],
      ['privacy_cookies', true],
      ['privacy_third', true],
      ['privacy_own_db', true],
      ['privacy_spam', (bool) $s->get('exclude_flagged')],
    ];
  }

  private function lists(): array {
    $geo   = $this->og->handler('analytics:geo');
    $path  = $geo->databasePath();
    $sched = $this->og->handler('analytics:processor')->schedule();
    return [
      'geo'  => [
        'installed'  => $path !== null,
        'updated_at' => $path ? (filemtime($path) ?: null) : null,
        'next_at'    => $sched['geo']['next'] ?? null,
      ],
      'spam' => $this->og->handler('analytics:spam-list')->info(),
      'devices' => $this->og->handler('analytics:device-list')->info() + ['next_at' => $sched['device_list']['next'] ?? null],
    ];
  }

  private function traffic(): array {
    $t = $this->og->handler('analytics:traffic');
    return $t->last() ?? $t->run();
  }

  private function database(): array {
    $prefix = $this->og->db->prefixFor('app');
    $rows   = $this->og->db->raw("
      SELECT table_name AS name, data_length + index_length AS bytes
      FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ?
    ", [addcslashes($prefix, '_%\\') . '%']);
    $total = $summaries = 0;
    foreach ($rows as $r) {
      $name  = substr((string) $r['name'], strlen($prefix));
      $bytes = (int) $r['bytes'];
      $total += $bytes;
      if (str_starts_with($name, 'daily_')) {
        $summaries += $bytes;
      }
    }
    return ['total' => $total, 'summaries' => $summaries, 'detail' => $total - $summaries];
  }

  private function data(): array {
    $p   = $this->og->db->prefixFor('app');
    $min = $this->og->db->raw("SELECT MIN(viewed_at) AS d FROM {$p}views")[0]['d'] ?? null;
    $sum = $this->og->db->raw("SELECT COUNT(DISTINCT date) AS n, MIN(date) AS first FROM {$p}daily_totals")[0] ?? [];
    return [
      'detail_since'   => $min ? substr((string) $min, 0, 10) : null,
      'summary_days'   => (int) ($sum['n'] ?? 0),
      'summary_since'  => $sum['first'] ?? null,
    ];
  }

  private function processing(): array {
    $track = $this->og->load('handler', 'analytics:track');
    $dir   = $this->og->storage($track::QUEUE);
    $lines = 0;
    $files = array_merge($this->og->file->files($dir, 'tracking-*.jsonl'), $this->og->file->files($dir, 'tracking-*.processing'));
    foreach ($files as $f) {
      $lines += substr_count((string) $this->og->file->read($f, ''), "\n");
    }
    $check = $this->og->handler('analytics:processor')->check();
    return [
      'queue_lines' => $lines,
      'queue_files' => count($files),
      'last_cycle'  => $check['last'] ? $this->og->date->toMysql('@' . $check['last']) : null,
      'next_in'     => max(0, (int) $check['next'] - time()),
      'mode'        => (string) $this->og->helper('analytics:settings')->get('traffic_mode'),
    ];
  }

  private function setup(): array {
    $ghost = $this->og->helper('analytics:ghost');
    $wp    = Og::isWordPress();
    return [
      'plugin_version'    => $wp ? (string) get_file_data($this->og->dir($this->og->slug() . '.php'), ['v' => 'Version'], 'plugin')['v'] : '',
      'timezone'          => $this->og->helper('analytics:time')->dayZoneName(),
      'ghost_mode'        => $wp && $ghost->enabled(),
      'endpoint'          => $wp ? $this->og->helper('analytics:endpoint')->url() : '',
      'geo_database'      => $this->og->handler('analytics:geo')->hasDatabase(),
      'journey'           => $this->og->helper('analytics:journey')->toArray(),
    ];
  }
}

