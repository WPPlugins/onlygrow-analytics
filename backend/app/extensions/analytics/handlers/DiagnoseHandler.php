<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class DiagnoseHandler implements OgAware {
  use OgAwareTrait;

  private const CACHE_PLUGINS = [
    'wp-rocket' => 'WP Rocket', 'litespeed-cache' => 'LiteSpeed Cache', 'autoptimize' => 'Autoptimize',
    'w3-total-cache' => 'W3 Total Cache', 'wp-super-cache' => 'WP Super Cache', 'wp-fastest-cache' => 'WP Fastest Cache',
    'sg-cachepress' => 'SiteGround Speed Optimizer', 'perfmatters' => 'Perfmatters', 'wp-optimize' => 'WP-Optimize',
    'breeze' => 'Breeze', 'hummingbird-performance' => 'Hummingbird', 'jetpack-boost' => 'Jetpack Boost',
    'nitropack' => 'NitroPack', 'flying-press' => 'FlyingPress', 'swift-performance-lite' => 'Swift Performance',
    'cache-enabler' => 'Cache Enabler', 'wp-cloudflare-page-cache' => 'Super Page Cache', 'cloudflare' => 'Cloudflare',
    'speed-optimizer' => 'Speed Optimizer', 'powered-cache' => 'Powered Cache', 'comet-cache' => 'Comet Cache',
    'async-javascript' => 'Async JavaScript', 'flying-scripts' => 'Flying Scripts',
  ];
  private const LOG_DAYS = 7;

  public function run(): array {
    $wp     = Og::isWordPress();
    $health = $this->og->handler('analytics:health')->status(true);
    $checks = [];
    if ($this->og->helper('analytics:settings')->get('tracking_paused')) {
      $checks[] = $this->check('paused', 'error');
    }
    if ($wp) {
      $checks[] = $this->tracker();
      $checks[] = $this->endpoint();
      $checks[] = $this->stateFile();
    }
    $checks[] = $this->traffic($health);
    $checks[] = $this->cycle($health);
    $checks[] = $this->periodic();
    $checks[] = $this->writable();
    if ($wp) {
      $checks[] = $this->cache();
      $checks[] = $this->you();
    }
    $checks[] = $this->geo();
    $checks[] = $this->php();
    $checks[] = $this->errors();
    return [
      'checks'   => $checks,
      'excluded' => $this->excluded(),
      'health'   => $health,
      'report'   => $this->report(),
    ];
  }

  private function check(string $id, string $status, array $data = []): array {
    return ['id' => $id, 'status' => $status, 'data' => $data];
  }

  private function tracker(): array {
    $res = $this->get(home_url('/'), true);
    if ($res === null) {
      return $this->check('tracker', 'warn', ['reason' => 'unreachable']);
    }
    [$code, $html] = $res;
    if ($code >= 400) {
      return $this->check('tracker', 'warn', ['reason' => 'http', 'code' => $code]);
    }
    if (!str_contains($html, 'ogAnalyticsConfig')) {
      return $this->check('tracker', $this->frontExcluded() ? 'info' : 'error');
    }
    if ($stale = $this->stale($html)) {
      return $stale;
    }
    $src  = $this->og->helper('analytics:ghost')->scriptUrl($this->og->dir($this->og->slug() . '.php'), 'public/app/analytics/js/tracker');
    $file = basename((string) wp_parse_url($src, PHP_URL_PATH));
    if (!preg_match('#<script\b[^>]*\bsrc=["\'][^"\']*' . preg_quote($file, '#') . '[^>]*>#i', $html, $tag)) {
      return $this->check('tracker', 'warn', ['reason' => 'combined', 'script' => $src]);
    }
    if (preg_match('#\btype=["\']([^"\']+)#i', $tag[0], $type) && !preg_match('#^(text|application)/javascript$|^module$#i', $type[1])) {
      return $this->check('tracker', 'warn', ['reason' => 'delayed', 'type' => $type[1]]);
    }
    $js = $this->get($src);
    if ($js !== null && $js[0] !== 200) {
      return $this->check('tracker', 'error', ['reason' => 'script', 'script' => $src, 'code' => $js[0]]);
    }
    return $this->check('tracker', 'ok', ['script' => $src]);
  }

  private function stale(string $html): ?array {
    $bare = static fn (string $u) => strtolower(rtrim((string) strtok($u, '?#'), '/'));
    $old  = [];
    if (preg_match('/ogAnalyticsConfig\s*=\s*(\{.*?\});/s', $html, $m) && is_array($cfg = json_decode($m[1], true))) {
      $served = (string) ($cfg['collectUrl'] ?? '');
      if ($served !== '' && $bare($served) !== $bare($this->og->helper('analytics:endpoint')->url())) {
        $old[] = ['kind' => 'endpoint', 'url' => $served, 'alive' => $this->collects($served)];
      }
    }
    if (preg_match('#<script\b[^>]*\bid=["\']og-(?:[a-z0-9]{8}|analytics-tracker)-js["\'][^>]*>#i', $html, $tag)
      && preg_match('#\bsrc=["\']([^"\']+)#i', $tag[0], $src)) {
      $served = html_entity_decode($src[1]);
      $now    = $this->og->helper('analytics:ghost')->scriptUrl($this->og->dir($this->og->slug() . '.php'), 'public/app/analytics/js/tracker');
      $ours = (bool) preg_match('#/[a-z0-9]{8}/a\.js|/' . preg_quote($this->og->slug(), '#') . '/public/app/analytics/js/tracker#', $served);
      if ($ours && $bare($served) !== $bare($now)) {
        $js = $this->get($served);
        $old[] = ['kind' => 'script', 'url' => $served, 'alive' => $js !== null && $js[0] === 200];
      }
    }
    if (!$old) {
      return null;
    }
    foreach ($old as $o) {
      if (!$o['alive']) {
        return $this->check('tracker', 'error', ['reason' => 'stale_dead', 'url' => $o['url']]);
      }
    }
    return $this->check('tracker', 'warn', ['reason' => 'stale', 'url' => $old[0]['url'], 'days' => $this->retiredDays($old[0]['url'])]);
  }

  private function collects(string $url): bool {
    $res = wp_remote_post($url, ['timeout' => 5, 'body' => '{}', 'headers' => ['Content-Type' => 'application/json'],
      'sslverify' => apply_filters('https_local_ssl_verify', false)]); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter, the same one spawn_cron() uses for loopback requests.
    $code = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
    return $code === 400 || ($code === 200 && str_contains($url, 'admin-ajax.php'));
  }

  private function retiredDays(string $url): ?int {
    $up   = wp_upload_dir(null, false);
    $path = (string) strtok($url, '?#');
    $path = str_starts_with($path, site_url('/')) ? ABSPATH . substr($path, strlen(site_url('/')))
      : (str_starts_with($path, $up['baseurl']) ? $up['basedir'] . substr($path, strlen($up['baseurl'])) : '');
    foreach ($this->og->helper('analytics:retired')->list() as $r) {
      if ($path !== '' && ($path === $r['path'] || str_starts_with($path, rtrim($r['path'], '/') . '/'))) {
        return max(0, (int) ceil(((int) $r['until'] - time()) / 86400));
      }
    }
    return null;
  }

  private function frontExcluded(): bool {
    $front = get_option('show_on_front') === 'page' ? (int) get_option('page_on_front') : 0;
    $types = (array) $this->og->helper('analytics:settings')->get('exclude_post_types');
    return $front > 0 && in_array(get_post_type($front), $types, true);
  }

  private function endpoint(): array {
    $t = $this->og->helper('analytics:endpoint')->test();
    if ($t['mode'] === 'ajax') {
      return $this->check('endpoint', 'warn', ['reason' => 'ajax', 'url' => $t['url']]);
    }
    return $this->check('endpoint', $t['ok'] ? 'ok' : 'error', ['url' => $t['url']]);
  }

  private function stateFile(): array {
    $ghost = $this->og->helper('analytics:ghost')->stateFile();
    $url   = $ghost ? $ghost[1] : onlygrow_analytics_uploads_url($this->og->uploads($this->og->load('handler', 'analytics:processor')::PUBLIC_STATE));
    $res   = $this->get($url);
    if ($res === null) {
      return $this->check('state', 'warn', ['reason' => 'unreachable', 'url' => $url]);
    }
    $json = json_decode($res[1], true);
    return $this->check('state', $res[0] === 200 && is_array($json) && isset($json['next']) ? 'ok' : 'error', ['url' => $url, 'code' => $res[0]]);
  }

  private function traffic(array $h): array {
    $data = ['last_hit' => $h['last_hit'], 'quiet_minutes' => $h['quiet_minutes'], 'expected' => $h['expected']];
    return match ($h['state']) {
      'stopped' => $this->check('traffic', 'error', $data),
      'new'     => $this->check('traffic', 'info', $data),
      default   => $this->check('traffic', 'ok', $data),
    };
  }

  private function cycle(array $h): array {
    $check = $this->og->handler('analytics:processor')->check();
    $data  = ['last' => $check['last'] ?: null, 'files' => $check['queued_files'], 'oldest_hours' => $h['oldest_queue_hours']];
    return $this->check('cycle', $h['state'] === 'behind' ? 'error' : 'ok', $data);
  }

  private function periodic(): array {
    $late = [];
    foreach ($this->og->handler('analytics:processor')->schedule() as $name => $job) {
      if ($job['last'] && $job['every'] > 0 && time() - $job['last'] > 2 * $job['every'] + 86400) {
        $late[] = $name;
      }
    }
    return $this->check('periodic', $late ? 'warn' : 'ok', ['late' => $late]);
  }

  private function writable(): array {
    $track = $this->og->load('handler', 'analytics:track');
    $bad   = [];
    foreach ([$this->og->storage($track::QUEUE), $this->og->uploads('analytics')] as $dir) {
      if (is_dir($dir) && !wp_is_writable($dir)) {
        $bad[] = $dir;
      }
    }
    return $this->check('writable', $bad ? 'error' : 'ok', ['dirs' => $bad]);
  }

  private function cache(): array {
    $found = [];
    foreach ((array) get_option('active_plugins', []) as $plugin) {
      $dir = strtok((string) $plugin, '/');
      if (isset(self::CACHE_PLUGINS[$dir])) {
        $found[] = self::CACHE_PLUGINS[$dir];
      }
    }
    if ($found) {
      return $this->check('cache', 'warn', ['plugins' => $found]);
    }
    return $this->check('cache', defined('WP_CACHE') && WP_CACHE ? 'info' : 'ok');
  }

  private function you(): array {
    $s    = $this->og->helper('analytics:settings');
    $user = wp_get_current_user();
    $why  = [];
    if (!$s->get('count_logged_in')) {
      $why[] = 'logged_in';
    } elseif (array_intersect((array) $user->roles, (array) $s->get('exclude_roles'))
      || apply_filters('onlygrow_analytics_exclude_user', false, $user)) {
      $why[] = 'role';
    }
    require_once $this->og->appDir('extensions/analytics/lib/Collector.php');
    $ip   = \OnlygrowAnalytics\App\Analytics\Lib\Collector::ip($_SERVER, (string) $s->get('dev_ip'));
    $from = \OnlygrowAnalytics\App\Analytics\Lib\Collector::ipFrom($_SERVER)[1];
    foreach ((array) $s->get('exclude_ips') as $rule) {
      if (\OnlygrowAnalytics\App\Analytics\Lib\Collector::ipMatches($ip, (string) $rule)) {
        $why[] = 'ip';
        break;
      }
    }
    return $this->check('you', $why ? 'info' : 'ok', ['why' => $why, 'ip' => $ip, 'from' => $from]);
  }

  private function geo(): array {
    return $this->check('geo', $this->og->handler('analytics:geo')->hasDatabase() ? 'ok' : 'warn');
  }

  private function php(): array {
    $data = ['version' => PHP_VERSION, 'memory' => (string) ini_get('memory_limit'), 'time' => (int) ini_get('max_execution_time')];
    return $this->check('php', version_compare(PHP_VERSION, '8.1', '>=') ? 'ok' : 'error', $data);
  }

  private function errors(): array {
    $since = gmdate('Y-m-d', time() - self::LOG_DAYS * 86400);
    $list  = [];
    foreach ($this->og->log->recent(200) as $e) {
      $level = strtoupper((string) ($e['level'] ?? ''));
      $wanted = $level === 'ERROR' || ($level === 'WARNING' && ($e['layer'] ?? '') === 'app');
      if ($wanted && (string) ($e['time'] ?? '') >= $since) {
        $list[] = ['time' => substr((string) $e['time'], 0, 19), 'level' => $level, 'module' => (string) ($e['module'] ?? ''), 'message' => (string) ($e['message'] ?? '')];
      }
    }
    $errors = count(array_filter($list, static fn ($e) => $e['level'] === 'ERROR'));
    return $this->check('errors', $list ? 'warn' : 'ok', ['errors' => $errors, 'warnings' => count($list) - $errors, 'last' => array_slice($list, 0, 10)]);
  }

  private function excluded(): array {
    $t     = $this->og->db->prefixFor('app') . 'daily_excluded';
    $today = $this->og->helper('analytics:time')->today();
    $d7    = gmdate('Y-m-d', (int) strtotime($today . ' -6 days'));
    $d30   = gmdate('Y-m-d', (int) strtotime($today . ' -29 days'));
    $rows  = $this->og->db->raw(
      "SELECT reason, SUM(CASE WHEN date = ? THEN views ELSE 0 END) AS today, SUM(CASE WHEN date >= ? THEN views ELSE 0 END) AS d7,
         SUM(views) AS d30 FROM {$t} WHERE date >= ? GROUP BY reason ORDER BY d30 DESC",
      [$today, $d7, $d30]
    );
    $since = $this->og->db->raw("SELECT MIN(date) AS d FROM {$t}")[0]['d'] ?? null;
    return [
      'since' => $since,
      'rows'  => array_map(static fn ($r) => ['reason' => (string) $r['reason'], 'today' => (int) $r['today'], 'd7' => (int) $r['d7'], 'd30' => (int) $r['d30']], $rows),
    ];
  }

  private function report(): array {
    $wp = Og::isWordPress();
    return [
      'plugin'    => $wp ? (string) get_file_data($this->og->dir($this->og->slug() . '.php'), ['v' => 'Version'], 'plugin')['v'] : '',
      'framework' => Og::frameworkVersion(),
      'wordpress' => $wp ? (string) get_bloginfo('version') : '',
      'php'       => PHP_VERSION,
      'timezone'  => $this->og->helper('analytics:time')->dayZoneName(),
      'mode'      => (string) $this->og->helper('analytics:settings')->get('traffic_mode'),
      'ghost'     => $wp && $this->og->helper('analytics:ghost')->enabled(),
    ];
  }

  private function get(string $url, bool $asVisitor = false): ?array {
    $res = wp_remote_get($url, [
      'timeout'   => 8,
      'sslverify' => apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter, the same one spawn_cron() uses for loopback requests.
      'headers'   => $asVisitor ? [] : ['Cache-Control' => 'no-cache'],
    ]);
    return is_wp_error($res) ? null : [(int) wp_remote_retrieve_response_code($res), (string) wp_remote_retrieve_body($res)];
  }
}

