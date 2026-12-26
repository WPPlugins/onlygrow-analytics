<?php
namespace OnlygrowAnalytics\App\Analytics\Lib;

final class Collector {

  private const ACTIONS  = ['pageview', 'heartbeat', 'event', 'plugin', 'leave'];
  public const REASONS  = ['no_ua', 'user_agent', 'ip', 'rule', 'comment_spam', 'country'];
  private const UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
  private const BOTS = [
    'bot', 'spider', 'crawl', 'slurp', 'headlesschrome', 'phantomjs', 'puppeteer', 'playwright', 'selenium',
    'lighthouse', 'pagespeed', 'gtmetrix', 'pingdom', 'facebookexternalhit', 'meta-externalagent',
    'mediapartners-google', 'apis-google', 'feedfetcher', 'python-', 'go-http-client', 'okhttp', 'node-fetch',
    'axios/', 'curl/', 'wget/', 'libwww', 'httpclient', 'scrapy', 'prerender',
    'seo', 'preview', 'headless', 'monitor', 'uptime', 'statuscake', 'validator', 'scanner', 'java/', 'http-client', 'http_client',
    'googleother', 'google-inspectiontool', 'google-read-aloud', 'google-extended', 'google-safety', 'duplexweb',
    'ia_archiver', 'archive.org', 'chatgpt', 'claude-web', 'anthropic', 'perplexity', 'cohere-ai',
    'site24x7', 'newrelic', 'datadog', 'checkly', 'undici', 'guzzle', 'httpx', 'aiohttp', 'postmanruntime', 'insomnia',
    'zgrab', 'masscan', 'nmap', 'nikto', 'sqlmap', 'wpscan', 'cache-warm', 'wp rocket/preload',
  ];
  private const NOT_BOTS = ['cubot'];
  private const UA_MIN = 20;

  private const BOT_TRAITS = 2;

  public const MAX_BODY = 16384;
  private const MAX_DATA = 4096;

  private const PROBES = [
    '#\bon[a-z]{3,}\s*=#i',
    '#<(?:script|iframe|svg|img|object|embed)\b|<[a-z][a-z0-9]*\s[^>]*=#i',
    '#\b(?:javascript|vbscript)\s*:#i',
    '#\b(?:alert|prompt|confirm|eval|atob|String\.fromCharCode)\s*\(#i',
    '#expression\s*\(|65787072657373696f6e#i',
    '#(?:[$\#*@]?\{|@\()[^{}()]*\d\s*\*\s*\d[^{}()]*[})]#',
    '#\bunion\b.{0,40}\bselect\b|\b(?:sleep|benchmark|pg_sleep)\s*\(\s*\d|\bwaitfor\s+delay\b#is',
    '#[\'"]\s*(?:or|and)\s+[\'"]?\d+[\'"]?\s*=\s*[\'"]?\d#i',
    '#(?:\.\./){2}|/etc/passwd|\bwp-config\.php\b#i',
  ];

  public static function body(array $server, string $input = 'php://input'): mixed {
    if ((int) ($server['CONTENT_LENGTH'] ?? 0) > self::MAX_BODY) {
      return 413;
    }
    $raw = file_get_contents($input, false, null, 0, self::MAX_BODY + 1); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- runs WITHOUT WordPress (generated endpoint): reads the request body, capped.
    if ($raw === false) {
      return null;
    }
    return strlen($raw) > self::MAX_BODY ? 413 : json_decode($raw, true);
  }

  public static function collect(mixed $data, array $server, array $cfg): int {
    if (!is_array($data) || !in_array($data['action'] ?? '', self::ACTIONS, true)) {
      return 400;
    }
    $action = $data['action'];
    if (!empty($cfg['paused'])) {
      return 204;
    }
    if (!empty($server['HTTP_SEC_PURPOSE']) || ($server['HTTP_PURPOSE'] ?? '') === 'prefetch'
      || ($server['HTTP_SEC_FETCH_MODE'] ?? '') === 'navigate') {
      return 204;
    }
    $ua     = substr((string) ($server['HTTP_USER_AGENT'] ?? ''), 0, 500);
    $ip     = self::ip($server, (string) ($cfg['dev_ip'] ?? ''));
    $now    = time();
    $reason = self::excluded($ua, $ip, (array) ($cfg['exclude_user_agents'] ?? []), (array) ($cfg['exclude_ips'] ?? []));
    if ($reason !== null) {
      return self::skip($action, $reason, $now, $cfg);
    }
    $flag = self::isBot($ua) ? 2 : 0;
    if ($flag === 0 && $action === 'pageview' && self::traits($data['bt'] ?? 0) >= self::BOT_TRAITS) {
      $flag = 2;
    }

    $payload = ['action' => $action, 'timestamp' => $now, 'ip' => $ip, 'user_agent' => $ua];
    if ($action === 'pageview' && ($cc = self::cfCountry($server)) !== '') {
      $payload['cc'] = $cc;
    }
    if ($action === 'pageview' && !empty($server['HTTP_SEC_CH_UA'])) {
      $payload['ch'] = substr(self::text((string) $server['HTTP_SEC_CH_UA']), 0, 255);
    }
    $payload += match ($action) {
      'pageview'  => self::pageview($data, (array) ($cfg['track_url_params'] ?? []), (string) ($cfg['user_secret'] ?? ''), (array) ($cfg['click_ids'] ?? [])),
      'heartbeat' => [
        'session_token' => self::token($data['session_token'] ?? ''),
        'view_token'    => self::token($data['view_token'] ?? ''),
        'duration'      => max(0, (int) ($data['duration'] ?? 0)),
      ],
      'leave'     => [
        'session_token' => self::token($data['session_token'] ?? ''),
        'view_token'    => self::token($data['view_token'] ?? ''),
      ],
      'event'     => [
        'session_token' => self::token($data['session_token'] ?? ''),
        'view_token'    => self::token($data['view_token'] ?? ''),
        'event_type'    => substr(self::text($data['event_type'] ?? ''), 0, 100),
        'event_data'    => self::data($data['event_data'] ?? null),
      ],
      'plugin' => [
        'session_token' => self::token($data['session_token'] ?? ''),
        'view_token'    => self::token($data['view_token'] ?? ''),
        'plugin_slug'   => substr(self::text($data['plugin_slug'] ?? ''), 0, 100),
        'plugin_action' => substr(self::text($data['plugin_action'] ?? ''), 0, 50),
        'plugin_data'   => self::data($data['plugin_data'] ?? null),
      ],
    };
    if ($payload['session_token'] === '' || ($action === 'pageview' && $payload['visitor_token'] === '')) {
      return 400;
    }
    $rules = (array) ($cfg['exclude_rules'] ?? []);
    if ($rules && self::ruleMatches($rules, [$ua, (string) ($payload['url'] ?? ''), (string) ($payload['referrer'] ?? '')])) {
      return self::skip($action, 'rule', $now, $cfg);
    }
    if ($action === 'pageview' && ($file = (string) ($cfg['comment_spam_file'] ?? '')) !== ''
      && self::commentSpam($ip, (string) ($payload['referrer'] ?? ''), $file)) {
      return self::skip($action, 'comment_spam', $now, $cfg);
    }
    if ($flag === 0 && $action === 'pageview' && !empty($cfg['block_referrer_spam'])
      && self::isSpamReferrer($payload['referrer'], $payload['url'], (array) ($cfg['spam_files'] ?? []))) {
      $flag = 1;
    }
    if ($flag === 0 && $action === 'pageview' && self::isProbe($payload['url'])) {
      $flag = 2;
    }
    if ($flag > 0) {
      $payload['flag'] = $flag;
    }

    return self::append($payload, $now, $cfg);
  }

  private static function skip(string $action, string $reason, int $now, array $cfg): int {
    if ($action === 'pageview') {
      self::append(['action' => 'excluded', 'timestamp' => $now, 'reason' => $reason], $now, $cfg);
    }
    return 204;
  }

  private static function append(array $payload, int $now, array $cfg): int {
    $dir = rtrim((string) ($cfg['queue_dir'] ?? ''), '/');
    if ($dir === '' || (!is_dir($dir) && !mkdir($dir, 0755, true))) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- runs WITHOUT WordPress (generated endpoint): wp_mkdir_p does not exist here.
      return 500;
    }
    $file = $dir . '/tracking-' . self::segment($now, (string) ($cfg['traffic_mode'] ?? 'balanced')) . '.jsonl';
    $line = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    return file_put_contents($file, $line, FILE_APPEND | LOCK_EX) === false ? 500 : 204; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- runs WITHOUT WordPress (generated endpoint): an atomic locked append, WP_Filesystem does not exist here.
  }

  private static function highEntropy(array $hx): string {
    $model = substr(trim((string) preg_replace('/[^A-Za-z0-9 _.+()\/-]/', '', (string) ($hx['m'] ?? ''))), 0, 64);
    $pv    = (string) ($hx['pv'] ?? '');
    $pv    = preg_match('/^\d{1,3}(?:\.\d{1,6}){0,3}$/', $pv) ? $pv : '';
    $ff    = array_values(array_intersect(['Desktop', 'Mobile', 'Tablet', 'XR', 'EInk', 'Watch', 'Automotive'], (array) ($hx['ff'] ?? [])));
    return $model === '' && $pv === '' && !$ff ? '' : $model . '|' . $pv . '|' . implode(',', $ff);
  }

  private static function pageview(array $data, array $allowedParams, string $userSecret, array $clickIds = []): array {
    $status = (int) ($data['page_status'] ?? 200);
    $out = [
      'visitor_token' => self::token($data['visitor_token'] ?? ''),
      'session_token' => self::token($data['session_token'] ?? ''),
      'view_token'    => self::token($data['view_token'] ?? ''),
      'url'           => self::url($data['url'] ?? ''),
      'referrer'      => self::url($data['referrer'] ?? ''),
      'title'         => substr(self::text($data['title'] ?? ''), 0, 500),
      'viewport'      => substr(self::text($data['viewport'] ?? ''), 0, 20),
      'page_status'   => in_array($status, [200, 404, 410], true) ? $status : 200,
    ];
    $mtp = (int) ($data['mtp'] ?? 0);
    if ($mtp > 0) {
      $out['mtp'] = min($mtp, 32);
    }
    if (is_array($data['hx'] ?? null)) {
      $hx = self::highEntropy($data['hx']);
      if ($hx !== '') {
        $out['hx'] = $hx;
      }
    }
    if (is_array($data['utm'] ?? null)) {
      $utm = [];
      foreach (self::UTM_KEYS as $k) {
        if (!empty($data['utm'][$k])) {
          $utm[$k] = substr(self::text($data['utm'][$k]), 0, 255);
        }
      }
      if ($utm) {
        $out['utm'] = $utm;
      }
    }
    if (is_array($data['params'] ?? null)) {
      $params = [];
      foreach ($data['params'] as $k => $v) {
        $k = substr(self::text((string) $k), 0, 100);
        if ($k !== '' && (!$allowedParams || in_array($k, $allowedParams, true) || in_array($k, $clickIds, true))) {
          $params[$k] = substr(self::text((string) $v), 0, 500);
        }
      }
      if ($params) {
        $out['params'] = $params;
      }
    }
    $uid = self::user($data['user'] ?? null, $userSecret);
    if ($uid) {
      $out['wp_user_id'] = $uid;
    }

    if (is_array($data['device_profile'] ?? null)) {
      $dp = $data['device_profile'];
      $out['device_profile'] = [
        'tz'  => substr(self::text($dp['tz'] ?? ''), 0, 100),
        'dm'  => isset($dp['dm']) && is_numeric($dp['dm']) ? (float) $dp['dm'] : null,
        'ts'  => (int) ($dp['ts'] ?? 0),
        'cd'  => (int) ($dp['cd'] ?? 0),
        'lg'  => substr(self::text($dp['lg'] ?? ''), 0, 500),
        'dnt' => substr(self::text((string) ($dp['dnt'] ?? '')), 0, 10),
        'ce'  => (int) ($dp['ce'] ?? 0),
        'aw'  => (int) ($dp['aw'] ?? 0),
        'ah'  => (int) ($dp['ah'] ?? 0),
        'sw'  => min(max((int) ($dp['sw'] ?? 0), 0), 20000),
        'sh'  => min(max((int) ($dp['sh'] ?? 0), 0), 20000),
        'pr'  => isset($dp['pr']) && is_numeric($dp['pr']) ? round(min(max((float) $dp['pr'], 0), 99), 2) : null,
      ];
    }
    return $out;
  }

  public static function userSignature(int $id, string $secret): string {
    return substr(hash_hmac('sha256', (string) $id, $secret), 0, 20);
  }

  private static function user(mixed $user, string $secret): ?int {
    if ($secret === '' || !is_array($user) || !isset($user['id'], $user['sig'])) {
      return null;
    }
    $id = (int) $user['id'];
    return $id > 0 && hash_equals(self::userSignature($id, $secret), (string) $user['sig']) ? $id : null;
  }

  private static function segment(int $ts, string $mode): string {
    if ($mode !== 'high_traffic') {
      return gmdate('Y-m-d-H', $ts);
    }
    return gmdate('Y-m-d-H', $ts) . '-' . str_pad((string) ((int) floor((int) gmdate('i', $ts) / 5) * 5), 2, '0', STR_PAD_LEFT);
  }

  private const CLOUDFLARE = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
    '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
  ];

  public static function ip(array $server, string $devIp): string {
    $ip = self::ipFrom($server)[0];
    return $devIp !== '' && in_array($ip, ['127.0.0.1', '::1', '0.0.0.0'], true) ? $devIp : $ip;
  }

  public static function ipFrom(array $server): array {
    $remote = (string) ($server['REMOTE_ADDR'] ?? '');
    if (filter_var($remote, FILTER_VALIDATE_IP) === false) {
      return ['0.0.0.0', 'remote'];
    }
    $cf    = static fn (string $ip): bool => (bool) array_filter(self::CLOUDFLARE, static fn ($r) => self::ipMatches($ip, $r));
    $local = static fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    if ($cf($remote)) {
      $ip = self::bare((string) ($server['HTTP_CF_CONNECTING_IP'] ?? ''));
      return filter_var($ip, FILTER_VALIDATE_IP) !== false ? [$ip, 'cloudflare'] : [$remote, 'remote'];
    }
    if ($local($remote)) {
      foreach (array_reverse(array_map([self::class, 'bare'], explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '')))) as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP) !== false && !$local($ip) && !$cf($ip)) {
          return [$ip, 'proxy'];
        }
      }
      $real = self::bare((string) ($server['HTTP_X_REAL_IP'] ?? ''));
      if (filter_var($real, FILTER_VALIDATE_IP) !== false && !$local($real)) {
        return [$real, 'proxy'];
      }
    }
    return [$remote, 'remote'];
  }

  private static function bare(string $ip): string {
    $ip = trim($ip);
    if (preg_match('/^\[([0-9a-f:.]+)\](?::\d+)?$/i', $ip, $m) || preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $ip, $m)) {
      return $m[1];
    }
    return $ip;
  }

  private static function cfCountry(array $server): string {
    $cc = strtoupper(trim((string) ($server['HTTP_CF_IPCOUNTRY'] ?? '')));
    if (!preg_match('/^[A-Z]{2}$/', $cc) || in_array($cc, ['XX', 'T1'], true)) {
      return '';
    }
    return self::ipFrom($server)[1] === 'cloudflare' ? $cc : '';
  }

  public static function isBot(string $ua): bool {
    if (strlen(trim($ua)) < self::UA_MIN) {
      return true;
    }
    $ua = str_ireplace(self::NOT_BOTS, '', $ua);
    foreach (self::BOTS as $p) {
      if (stripos($ua, $p) !== false) {
        return true;
      }
    }
    return (bool) preg_match('~https?://|\bwww\.[a-z0-9-]+\.|[a-z0-9._%+-]+@[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}~i', $ua);
  }

  private static function traits(mixed $bits): int {
    return is_int($bits) || (is_string($bits) && ctype_digit($bits)) ? substr_count(decbin(((int) $bits) & 63), '1') : 0;
  }

  private static function excluded(string $ua, string $ip, array $agents, array $ips): ?string {
    if ($ua === '') {
      return 'no_ua';
    }
    foreach ($agents as $p) {
      if ($p !== '' && stripos($ua, (string) $p) !== false) {
        return 'user_agent';
      }
    }
    foreach ($ips as $rule) {
      if (self::ipMatches($ip, (string) $rule)) {
        return 'ip';
      }
    }
    return null;
  }

  public static function anonymizeIp(string $ip): string {
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
      return substr($ip, 0, (int) strrpos($ip, '.')) . '.0';
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
      return (string) inet_ntop(substr((string) inet_pton($ip), 0, 6) . str_repeat("\0", 10));
    }
    return $ip;
  }

  public static function ipMatches(string $ip, string $rule): bool {
    $rule = trim($rule);
    if ($rule === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
      return false;
    }
    $bin = inet_pton($ip);
    if (str_contains($rule, '*')) {
      $ipParts = explode('.', $ip);
      $parts   = explode('.', $rule);
      if (count($ipParts) !== 4 || count($parts) !== 4) {
        return false;
      }
      foreach ($parts as $i => $part) {
        if ($part !== '*' && $part !== $ipParts[$i]) {
          return false;
        }
      }
      return true;
    }
    if (str_contains($rule, '/')) {
      [$net, $bits] = explode('/', $rule, 2);
      $netBin = filter_var($net, FILTER_VALIDATE_IP) !== false ? inet_pton($net) : false;
      if ($netBin === false || strlen($netBin) !== strlen($bin) || !ctype_digit($bits) || (int) $bits > strlen($bin) * 8) {
        return false;
      }
      $bits  = (int) $bits;
      $bytes = intdiv($bits, 8);
      if (substr($bin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
        return false;
      }
      $rest = $bits % 8;
      if ($rest === 0) {
        return true;
      }
      $mask = chr((0xff << (8 - $rest)) & 0xff);
      return (ord($bin[$bytes]) & ord($mask)) === (ord($netBin[$bytes]) & ord($mask));
    }
    return filter_var($rule, FILTER_VALIDATE_IP) !== false && inet_pton($rule) === $bin;
  }

  public static function isRule(string $rule): bool {
    $rule = trim($rule);
    if (!preg_match('#^/(.+)/([imsxu]*)$#s', $rule)) {
      return mb_strlen($rule) >= 3 && mb_strlen($rule) <= 200;
    }
    set_error_handler(static fn () => true); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- not debug code: compile-tests the user's regex once, when the settings are saved, without emitting a PHP warning; restored right after.
    $ok = preg_match($rule, '') !== false;
    restore_error_handler();
    return $ok && strlen($rule) <= 300;
  }

  public static function ruleMatches(array $rules, array $subjects): bool {
    foreach ($rules as $rule) {
      $rule = (string) $rule;
      $regex = (bool) preg_match('#^/(.+)/([imsxu]*)$#s', $rule);
      foreach ($subjects as $subject) {
        if ($subject === '') {
          continue;
        }
        if ($regex ? preg_match($rule, $subject) === 1 : stripos($subject, $rule) !== false) {
          return true;
        }
      }
    }
    return false;
  }

  public static function isSpamReferrer(string $referrer, string $url, array $files): bool {
    $host = strtolower((string) parse_url($referrer, PHP_URL_HOST)); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- runs WITHOUT WordPress (generated endpoint): wp_parse_url does not exist here.
    if ($host === '' || $host === strtolower((string) parse_url($url, PHP_URL_HOST))) { // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- runs WITHOUT WordPress (generated endpoint).
      return false;
    }
    $list = [];
    foreach ($files as $file) {
      if (is_file((string) $file)) {
        $list = array_flip(file((string) $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
        break;
      }
    }
    for ($h = $host; substr_count($h, '.') >= 1; $h = substr($h, strpos($h, '.') + 1)) {
      if (isset($list[$h])) {
        return true;
      }
    }
    return false;
  }

  public static function isProbe(string $url): bool {
    $parts = parse_url($url); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- runs WITHOUT WordPress (generated endpoint): wp_parse_url does not exist here.
    if (!is_array($parts)) {
      return false;
    }
    $values = [rawurldecode((string) ($parts['path'] ?? '')), urldecode((string) ($parts['query'] ?? ''))];
    if (($parts['query'] ?? '') !== '') {
      parse_str((string) $parts['query'], $q);
      array_walk_recursive($q, static function ($v) use (&$values) { $values[] = (string) $v; });
    }
    foreach ($values as $v) {
      foreach ([$v, html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8')] as $text) {
        foreach (self::PROBES as $p) {
          if (preg_match($p, $text)) {
            return true;
          }
        }
      }
    }
    return false;
  }

  public static function commentSpam(string $ip, string $referrer, string $file): bool {
    if (!is_file($file)) {
      return false;
    }
    $host = strtolower((string) parse_url($referrer, PHP_URL_HOST)); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- runs WITHOUT WordPress (generated endpoint): wp_parse_url does not exist here.
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
      [$kind, $v] = array_pad(explode(' ', $line, 2), 2, '');
      if (($kind === 'ip' && $v === $ip) || ($kind === 'ipp' && $v !== '' && str_starts_with($ip, $v))
        || ($kind === 'dom' && $host !== '' && ($host === $v || str_ends_with($host, '.' . $v)))) {
        return true;
      }
    }
    return false;
  }

  public static function cleanSpamList(string $raw): array {
    $out = [];
    foreach (preg_split('/\R/', $raw) ?: [] as $line) {
      $d = strtolower(trim($line));
      if ($d !== '' && strlen($d) <= 253 && preg_match('/^([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $d)) {
        $out[$d] = true;
      }
    }
    ksort($out);
    return array_keys($out);
  }

  public static function isIpRule(string $rule): bool {
    $rule = trim($rule);
    if (str_contains($rule, '*')) {
      return $rule !== '*.*.*.*' && (bool) preg_match('/^(\d{1,3}|\*)(\.(\d{1,3}|\*)){3}$/', $rule)
        && !array_filter(explode('.', $rule), fn ($p) => $p !== '*' && (int) $p > 255);
    }
    if (str_contains($rule, '/')) {
      [$net, $bits] = explode('/', $rule, 2);
      $netBin = filter_var($net, FILTER_VALIDATE_IP) !== false ? inet_pton($net) : false;
      return $netBin !== false && ctype_digit($bits) && (int) $bits <= strlen($netBin) * 8;
    }
    return filter_var($rule, FILTER_VALIDATE_IP) !== false;
  }

  private static function text(mixed $v): string {
    return is_scalar($v) ? trim(strip_tags((string) preg_replace('@<(script|style)[^>]*?>.*?</\1>@si', '', (string) $v))) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- runs WITHOUT WordPress (generated endpoint): wp_strip_all_tags does not exist here.
  }

  private static function url(mixed $v): string {
    return is_string($v) ? substr((string) filter_var(trim($v), FILTER_SANITIZE_URL), 0, 2048) : '';
  }

  private static function data(mixed $v): array {
    return is_array($v) && strlen((string) json_encode($v)) <= self::MAX_DATA ? $v : [];
  }

  private static function token(mixed $v): string {
    return is_string($v) && preg_match('/^[A-Za-z0-9-]{1,64}$/', $v) ? $v : '';
  }
}

