<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;
use Throwable;

final class ProcessorHandler implements OgAware {
  use OgAwareTrait;

  public const LOCK   = 'analytics-process';
  private const STATE = 'analytics/state.json';
  public const PUBLIC_STATE = 'analytics/process.json';
  private const LOG   = ['module' => 'analytics-process'];

  public function check(): array {
    $state = $this->state();
    $last  = (int) ($state['last_process'] ?? 0);
    $next  = (int) ($state['next'] ?? ($last + $this->interval()));
    $due   = time() >= $next;
    return [
      'should_process' => $due,
      'reason'         => $due ? 'due' : 'cooldown',
      'last'           => $last,
      'next'           => $next,
      'queued_files'   => count($this->queueFiles('jsonl')) + count($this->queueFiles('processing')),
    ];
  }

  public function run(bool $force = false, bool $withGeo = true, bool $now = false): array {
    $check = $this->check();
    if (!$force && !$now && !$check['should_process']) {
      $this->publish($check['next']);
      return ['status' => 'skipped', 'reason' => $check['reason']];
    }
    if ($this->og->throttle->hit(self::LOCK, 1, 300) > 0) {
      return ['status' => 'skipped', 'reason' => 'already_processing'];
    }

    ignore_user_abort(true);
    $settings = $this->og->helper('analytics:settings');
    $this->saveState(['last_process' => time(), 'next' => time() + $this->interval()]);
    $this->publish(time() + $this->interval());
    $seconds = (int) $settings->get($now && !$withGeo ? 'admin_cycle_seconds' : 'cycle_seconds');
    try {
      $totals = $this->og->db->withTimeout(0, fn () => $this->cycle($force, $withGeo, $force ? PHP_FLOAT_MAX : microtime(true) + max(1, $seconds)));
      $behind = $totals['deferred'] > 0 || $this->queueFiles('processing');
      $next   = time() + ($behind ? max(5, (int) $settings->get('process_catchup_seconds')) : $this->interval());
      $this->saveState(['next' => $next]);
      $this->publish($next);
      $totals['next_in'] = $next - time();
      return $totals;
    } finally {
      $this->og->throttle->clear(self::LOCK);
    }
  }

  private function publish(int $next): void {
    $this->og->file->disk('uploads')->putJson(self::PUBLIC_STATE, ['next' => $next]);
    if (function_exists('wp_upload_dir') && ($ghost = $this->og->helper('analytics:ghost')->stateFile())) {
      $this->og->file->write($ghost[0], (string) json_encode(['next' => $next]));
    }
    if (function_exists('wp_upload_dir')) {
      foreach ($this->og->helper('analytics:retired')->list('ghost') as $r) {
        if (is_dir($r['path'])) {
          $this->og->file->write($r['path'] . '/c.json', (string) json_encode(['next' => $next]));
        }
      }
    }
  }

  private function cycle(bool $force, bool $withGeo, float $deadline): array {
    $settings = $this->og->helper('analytics:settings');
    $mode     = (string) $settings->get('traffic_mode');
    $budget   = $force ? PHP_INT_MAX : (int) ($settings->get('max_lines_per_cycle')[$mode] ?? 20000);
    $file     = $this->og->file;
    $start    = microtime(true);

    foreach ($this->queueFiles('jsonl') as $jsonl) {
      $proc = substr($jsonl, 0, -strlen('.jsonl')) . '.processing';
      if (!$file->exists($proc)) {
        $file->move($jsonl, $proc);
      }
    }

    $totals = ['processed' => 0, 'pageview' => 0, 'heartbeat' => 0, 'event' => 0, 'excluded' => 0, 'skipped' => 0, 'errors' => 0, 'deferred' => 0];
    foreach ($this->queueFiles('processing') as $path) {
      if ($budget <= 0 || microtime(true) >= $deadline) {
        break;
      }
      $r = $this->processFile($path, $budget, $deadline);
      $budget -= $r['processed'];
      foreach ($r as $k => $v) {
        $totals[$k] = ($totals[$k] ?? 0) + $v;
      }
    }

    $this->cleanup((int) $settings->get('file_retention_hours'));

    try {
      $totals['bounces'] = $this->og->handler('analytics:session')->markBounces(
        (int) ((int) $settings->get('session_duration_ms') / 1000),
        (int) $settings->get('bounce_seconds')
      );
    } catch (Throwable $e) {
      $this->og->log->error('rebotes: ' . $e->getMessage(), [], self::LOG);
    }

    $totals['periodic'] = $this->periodic($force, $withGeo);
    $totals['elapsed']  = round(microtime(true) - $start, 3);
    $totals['status']   = 'processed';

    if ($totals['processed'] > 0 || $totals['errors'] > 0) {
      $this->og->log->info('ciclo de procesado', $totals, self::LOG);
    }
    if (function_exists('do_action')) {
      do_action('onlygrow_analytics_cycle', $totals);
    }
    return $totals;
  }

  private function processFile(string $path, int $budget, float $deadline = PHP_FLOAT_MAX): array {
    $lines    = array_values(array_filter(explode("\n", (string) $this->og->file->read($path, '')), 'strlen'));
    $counts   = ['processed' => 0, 'pageview' => 0, 'heartbeat' => 0, 'event' => 0, 'leave' => 0, 'excluded' => 0, 'skipped' => 0, 'errors' => 0, 'deferred' => 0];
    $recorder = $this->og->handler('analytics:recorder');
    $batch    = max(1, (int) $this->og->helper('analytics:settings')->get('batch_size'));
    $rest     = [];

    foreach ($lines as $i => $line) {
      if ($counts['processed'] >= $budget || ($i % 50 === 0 && $i > 0 && microtime(true) >= $deadline)) {
        $rest = array_slice($lines, $i);
        break;
      }
      $data = json_decode($line, true);
      $counts['processed']++;
      if (!is_array($data)) {
        $counts['errors']++;
        continue;
      }
      try {
        $counts[$recorder->apply($data)]++;
        if ($recorder->pending() >= $batch) {
          $recorder->flush();
        }
      } catch (Throwable $e) {
        $counts['errors']++;
        $this->og->log->error('línea no procesada: ' . $e->getMessage(), ['file' => basename($path), 'line' => $i + 1], self::LOG);
      }
    }

    try {
      $recorder->flush();
    } catch (Throwable $e) {
      $counts['errors']++;
      $this->og->log->error('lote no insertado: ' . $e->getMessage(), ['file' => basename($path)], self::LOG);
    }

    if ($rest) {
      $this->og->file->write($path, implode("\n", $rest) . "\n");
      $counts['deferred'] = count($rest);
    } else {
      $this->og->file->delete($path);
    }
    return $counts;
  }

  private function cleanup(int $hours): void {
    $files = array_merge($this->queueFiles('jsonl'), $this->queueFiles('processing'));
    if (!$files) {
      return;
    }
    $oldest = min(array_map(fn ($f) => $this->og->file->modified($f) ?? time(), $files));
    if ($oldest < time() - $hours * 3600) {
      $this->og->log->warning('cola atrasada: el procesado no da abasto', [
        'oldest_hours' => round((time() - $oldest) / 3600, 1),
        'files'        => count($files),
      ], self::LOG);
    }
  }

  private function periodic(bool $force, bool $withGeo = true): array {
    $state = $this->state();
    $done  = [];
    foreach ($this->periodicJobs($withGeo) as $name => $job) {
      $last = (int) ($state["last_{$name}"] ?? 0);
      $respect = !$force || in_array($name, ['geo', 'spam_list', 'device_list', 'sources_list', 'bot_list'], true) || $job['external'];
      if ($respect && $job['every'] > 0 && time() - $last < $job['every']) {
        continue;
      }
      if (in_array($name, ['geo', 'spam_list', 'device_list', 'sources_list', 'bot_list'], true)) {
        $this->saveState(["last_{$name}" => time()]);
      }
      try {
        $done[$name] = ($job['callback'])($force);
        if (!is_array($done[$name]) || (int) ($done[$name]['pending'] ?? 0) <= 0) {
          $this->saveState(["last_{$name}" => time()]);
        }
      } catch (Throwable $e) {
        $done[$name] = 'error';
        $this->og->log->error("periódico {$name}: " . $e->getMessage(), [], self::LOG);
      }
    }
    return $done;
  }

  private function periodicJobs(bool $withGeo): array {
    $settings = $this->og->helper('analytics:settings');
    $own = fn (string $handler) => fn (bool $force) => $this->og->handler($handler)->run($force);
    $geoHours = $this->og->handler('analytics:geo')->hasDatabase() ? (int) $settings->get('geo_update_days') * 24 : 6;

    $jobs = [
      'bots'        => ['every' => $this->og->load('handler', 'analytics:bots')::EVERY, 'callback' => $own('analytics:bots'), 'external' => false],
      'daily_stats' => ['every' => (int) $settings->get('daily_stats_interval_hours') * 3600, 'callback' => $own('analytics:daily-stats'), 'external' => false],
      'retention'   => ['every' => (int) $settings->get('retention_interval_hours') * 3600, 'callback' => $own('analytics:retention'), 'external' => false],
      'purge'       => ['every' => (int) $settings->get('purge_interval_hours') * 3600, 'callback' => $own('analytics:purge'), 'external' => false],
      'post_views'  => ['every' => 300, 'callback' => $own('analytics:post-views'), 'external' => false],
      'traffic'     => ['every' => 7 * 86400, 'callback' => $own('analytics:traffic'), 'external' => false],
      'retired'     => ['every' => 6 * 3600, 'callback' => fn (bool $force) => $this->og->helper('analytics:retired')->run(false), 'external' => false],
    ];
    $jobs['comment_spam'] = ['every' => $this->og->load('handler', 'analytics:comment-spam')::EVERY, 'callback' => $own('analytics:comment-spam'), 'external' => false];
    if ($settings->get('anonymize_ip')) {
      $jobs['anonymize'] = ['every' => 60, 'callback' => $own('analytics:anonymize'), 'external' => false];
    }
    if ($withGeo) {
      $jobs['geo'] = ['every' => $geoHours * 3600, 'callback' => $own('analytics:geo'), 'external' => false];
      $jobs['favicons'] = ['every' => 900, 'callback' => $own('analytics:favicon'), 'external' => false];
      if ((string) $settings->get('spam_source') !== '') {
        $spamHours = $this->og->handler('analytics:spam-list')->healthy() ? (int) $settings->get('spam_update_days') * 24 : 6;
        $jobs['spam_list'] = ['every' => $spamHours * 3600, 'callback' => $own('analytics:spam-list'), 'external' => false];
      }
      if ((string) $settings->get('bots_source') !== '') {
        $botHours = $this->og->handler('analytics:bot-list')->healthy() ? (int) $settings->get('bots_update_days') * 24 : 6;
        $jobs['bot_list'] = ['every' => $botHours * 3600, 'callback' => $own('analytics:bot-list'), 'external' => false];
      }
      if ((string) $settings->get('sources_source') !== '') {
        $srcHours = $this->og->handler('analytics:sources-list')->healthy() ? (int) $settings->get('sources_update_days') * 24 : 6;
        $jobs['sources_list'] = ['every' => $srcHours * 3600, 'callback' => $own('analytics:sources-list'), 'external' => false];
      }
      if ((string) $settings->get('device_source') !== '') {
        $list = $this->og->handler('analytics:device-list');
        $devHours = $list->healthy() ? (int) $settings->get('device_update_days') * 24 : 6;
        $jobs['device_list'] = ['every' => $devHours * 3600, 'callback' => $own('analytics:device-list'), 'external' => false];
        if ($list->pending()) {
          $jobs['device_reclassify'] = ['every' => 60, 'callback' => fn () => $list->reclassify(), 'external' => false];
        }
      }
    }

    if (function_exists('apply_filters')) {
      foreach ((array) apply_filters('onlygrow_analytics_periodic', []) as $name => $job) {
        $name = (string) $name;
        if (isset($jobs[$name]) || !is_array($job) || !is_callable($job['callback'] ?? null) || (int) ($job['every'] ?? 0) <= 0) {
          $this->og->log->warning('periódico externo ignorado (nombre repetido, sin callback o sin every)', ['name' => $name], self::LOG);
          continue;
        }
        $jobs[$name] = ['every' => (int) $job['every'], 'callback' => $job['callback'], 'external' => true];
      }
    }
    return $jobs;
  }

  public function schedule(): array {
    $state = $this->state();
    $out   = [];
    foreach ($this->periodicJobs(true) as $name => $job) {
      $last       = isset($state["last_{$name}"]) ? (int) $state["last_{$name}"] : null;
      $out[$name] = ['last' => $last, 'every' => $job['every'], 'next' => $last ? $last + $job['every'] : null, 'external' => $job['external']];
    }
    return $out;
  }

  public function due(string $name): void {
    $this->saveState(["last_{$name}" => 0]);
  }

  private function interval(): int {
    $s = $this->og->helper('analytics:settings');
    return (int) ($s->get('process_interval')[(string) $s->get('traffic_mode')] ?? 150);
  }

  private function queueFiles(string $ext): array {
    $track = $this->og->load('handler', 'analytics:track');
    $files = $this->og->file->files($this->og->storage($track::QUEUE), "tracking-*.{$ext}");
    sort($files);
    return $files;
  }

  private function state(): array {
    return (array) $this->og->file->disk('storage')->json(self::STATE, []);
  }

  private function saveState(array $values): void {
    $this->og->file->disk('storage')->putJson(self::STATE, array_replace($this->state(), $values));
  }
}

