<?php
namespace OnlygrowAnalytics\App\Analytics\Helpers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class SettingsHelper implements OgAware {

  public const USER_AGENT = 'OnlyGrow-Analytics/1.0 (+https://onlygrow.co)';

  public static function downloadAgent(): string {
    if (!class_exists('OgCensus', false)) {
      return self::USER_AGENT;
    }
    $host = \OgCensus::sharedHost();
    return 'OnlyGrow-Analytics/1.0 (+https://onlygrow.co; ' . \OgCensus::siteType() . ($host !== '' ? '; ' . $host : '') . ')';
  }
  use OgAwareTrait;

  public const DEFAULTS = [
    'traffic_mode'            => 'balanced',
    'process_interval'        => ['balanced' => 150, 'high_traffic' => 60],
    'process_catchup_seconds' => 30,
    'cycle_seconds'           => 10,
    'admin_cycle_seconds'     => 3,
    'max_lines_per_cycle'     => ['balanced' => 20000, 'high_traffic' => 100000],
    'batch_size'              => 100,

    'file_retention_hours' => 6,

    'track_url_params' => ['fbclid', 'gclid', 'ref'],

    'ghost_mode' => true,

    'fingerprint' => false,

    'visitor_mode' => 'storage',

    'session_duration_ms'   => 1800000,
    'heartbeat_interval_ms' => 10000,
    'process_check_ms'      => 60000,

    'admin_process_seconds' => 5,

    'raw_retention_days'    => self::RAW_RETENTION_DAYS,
    'purge_interval_hours'  => 24,

    'daily_stats_interval_hours'     => 1,
    'retention_interval_hours'       => 24,
    'retention_periods_back'         => 16,
    'retention_periods_back_monthly' => 12,

    'count_logged_in' => true,
    'exclude_roles'   => ['administrator'],
    'ignore_browser'  => false,

    'bounce_seconds' => 10,

    'online_seconds' => 30,
    'online_leave_seconds' => 10,

    'exclude_ips'         => [],
    'exclude_post_types'  => [],
    'exclude_user_agents' => [],
    'exclude_rules'       => [],
    'block_referrer_spam' => true,
    'exclude_comment_spam' => true,
    'tracking_paused'      => false,
    'exclude_flagged'     => true,
    'bot_view_threshold'  => 300,
    'exclude_ips_input'   => 'rows',

    'geo_source'      => 'https://api.onlygrow.co/v1/db/dbip-city-lite.mmdb.gz',
    'geo_update_days' => 30,
    'spam_source'      => 'https://api.onlygrow.co/v1/db/referrer-spam.txt.gz',
    'spam_update_days' => 7,
    'device_source'      => 'https://api.onlygrow.co/v1/db/devices.json.gz',
    'device_update_days' => 15,
    'sources_source'      => 'https://api.onlygrow.co/v1/db/sources.json.gz',
    'sources_update_days' => 7,
    'bots_source'      => 'https://api.onlygrow.co/v1/db/bots.json.gz',
    'bots_update_days' => 15,

    'dev_ip' => '',

    'chart_theme'   => 'default',
    'chart_palette' => 'wordpress',
    'counter_position' => 'none',
    'counter_label'    => 'icon',
    'counter_text'     => '',
    'counter_min'      => 0,
    'week_start'       => 'wp',
    'chart_max_bars'   => '60',

    'views_column_types' => ['post', 'page'],
    'view_roles'         => ['administrator'],
    'views_column_label' => 'icon',
    'views_column_text'  => '',
    'editor_panel'       => true,
    'dashboard_widget'   => true,
    'admin_bar_views'    => true,

    'delete_on_uninstall' => false,
    'anonymize_ip'        => true,
  ];

  public const UNINSTALL_PHRASE = 'delete all data';

  public const RESET_PHRASE = 'reset statistics';

  public const RAW_RETENTION_DAYS = 548;
  public const VISITOR_MODES = ['storage', 'fingerprint', 'none'];

  public const ADMIN = [
    'views_column_label' => ['text', 'icon'],
  ];

  public const UI = [
    'chart_theme'   => ['default', 'classic'],
    'chart_palette' => ['wordpress', 'sunset', 'ga4'],
    'counter_position' => ['none', 'before', 'after'],
    'counter_label'    => ['text', 'icon'],
    'week_start'       => ['wp', '1', '0', '6'],
    'chart_max_bars'   => ['30', '45', '60', '75', '90'],
  ];

  public const UI_FLAGS = [];

  public function uiSchema(): array {
    $base   = ['choices' => self::UI, 'flags' => self::UI_FLAGS, 'defaults' => []];
    $schema = function_exists('apply_filters') ? apply_filters('onlygrow_analytics_settings_ui', $base) : $base;
    if (!is_array($schema)) {
      return $base;
    }
    $out = $base;
    foreach ((array) ($schema['choices'] ?? []) as $key => $allowed) {
      if (is_string($key) && is_array($allowed) && $allowed && !isset(self::UI[$key])) {
        $out['choices'][$key] = array_values(array_map('strval', array_filter($allowed, 'is_scalar')));
      }
    }
    foreach ((array) ($schema['flags'] ?? []) as $key) {
      if (is_string($key) && !in_array($key, $out['flags'], true)) {
        $out['flags'][] = $key;
      }
    }
    foreach ((array) ($schema['defaults'] ?? []) as $key => $value) {
      if (is_string($key) && is_scalar($value) && !array_key_exists($key, self::DEFAULTS)) {
        $out['defaults'][$key] = $value;
      }
    }
    return $out;
  }

  private ?array $stored = null;

  public function all(): array {
    return array_replace(self::DEFAULTS, $this->stored());
  }

  public function get(string $key, mixed $default = null): mixed {
    if ($key === 'raw_retention_days') {
      return self::RAW_RETENTION_DAYS;
    }
    return $this->stored()[$key] ?? self::DEFAULTS[$key] ?? $default;
  }

  public function ui(): array {
    $schema = $this->uiSchema();
    $out = [];
    foreach (array_keys($schema['choices']) as $key) {
      $out[$key] = $this->get($key, $schema['defaults'][$key] ?? null);
    }
    foreach ($schema['flags'] as $key) {
      $out[$key] = (bool) $this->get($key, $schema['defaults'][$key] ?? false);
    }
    $out['counter_text'] = (string) $this->get('counter_text');
    $out['counter_min']  = (int) $this->get('counter_min');
    return $out;
  }

  public function weekStart(): int {
    $v = (string) $this->get('week_start');
    $n = $v === 'wp' ? (function_exists('get_option') ? (int) get_option('start_of_week', 1) : 1) : (int) $v;
    return $n >= 0 && $n <= 6 ? $n : 1;
  }

  public function saveUi(array $input): array {
    $schema = $this->uiSchema();
    $clean = [];
    foreach ($schema['choices'] as $key => $allowed) {
      $value = $input[$key] ?? null;
      if (is_string($value) && in_array($value, $allowed, true)) {
        $clean[$key] = $value;
      }
    }
    foreach ($schema['flags'] as $key) {
      if (array_key_exists($key, $input)) {
        $clean[$key] = !empty($input[$key]);
      }
    }
    if (isset($input['counter_text'])) {
      $raw = (string) $input['counter_text'];
      $clean['counter_text'] = mb_substr(trim(function_exists('sanitize_text_field') ? sanitize_text_field($raw) : strip_tags($raw)), 0, 30); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- standalone fallback, WordPress uses sanitize_text_field.
    }
    if (array_key_exists('counter_min', $input)) {
      $clean['counter_min'] = min(10000000, max(0, (int) $input['counter_min']));
    }
    if ($clean) {
      $this->set($clean);
    }
    return $this->ui();
  }

  public function postTypes(): array {
    if (!Og::isWordPress()) {
      return [];
    }
    $out = [];
    foreach (get_post_types(['public' => true], 'objects') as $slug => $type) {
      if ($slug === 'attachment') {
        continue;
      }
      $out[] = [
        'value'   => (string) $slug,
        'label'   => (string) $type->labels->name,
        'desc'    => (string) $slug,
        'checked' => in_array($slug, self::DEFAULTS['views_column_types'], true),
      ];
    }
    return $out;
  }

  public function contentTypes(): array {
    return array_map(fn ($t) => ['value' => $t['value'], 'label' => $t['label'], 'desc' => $t['desc']], $this->postTypes());
  }

  public function admin(): array {
    $map = [];
    foreach ((array) $this->get('views_column_types') as $slug) {
      $map[$slug] = ['enabled' => true];
    }
    $out = [
      'views_column'       => (object) $map,
      'views_column_label' => $this->get('views_column_label'),
      'views_column_text'  => $this->viewsColumnText(),
      'editor_panel'       => (bool) $this->get('editor_panel'),
      'dashboard_widget'   => (bool) $this->get('dashboard_widget'),
      'admin_bar_views'    => (bool) $this->get('admin_bar_views'),
      'view_roles'         => (object) array_fill_keys(array_unique(array_merge(['administrator'], array_map('strval', (array) $this->get('view_roles')))), ['enabled' => true]),
    ];
    return $this->addonSection('load', 'admin', $out);
  }

  public function saveAdmin(array $input): array {
    $valid  = array_column($this->postTypes(), 'value');
    $chosen = [];
    foreach ((array) ($input['views_column'] ?? []) as $slug => $item) {
      $slug = (string) $slug;
      if (is_array($item) && !empty($item['enabled']) && in_array($slug, $valid, true)) {
        $chosen[] = $slug;
      }
    }
    $values = ['views_column_types' => array_values(array_unique($chosen))];
    if (isset($input['view_roles'])) {
      $valid = array_column($this->roles(), 'value');
      $roles = [];
      foreach ((array) $input['view_roles'] as $slug => $item) {
        if (is_array($item) && !empty($item['enabled']) && in_array((string) $slug, $valid, true)) {
          $roles[] = (string) $slug;
        }
      }
      $values['view_roles'] = array_values(array_unique(array_merge(['administrator'], $roles)));
    }
    foreach (self::ADMIN as $key => $allowed) {
      if (isset($input[$key]) && is_string($input[$key]) && in_array($input[$key], $allowed, true)) {
        $values[$key] = $input[$key];
      }
    }
    if (isset($input['views_column_text'])) {
      $raw  = (string) $input['views_column_text'];
      $text = mb_substr(trim(function_exists('sanitize_text_field') ? sanitize_text_field($raw) : strip_tags($raw)), 0, 30); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- standalone fallback, WordPress uses sanitize_text_field.
      $values['views_column_text'] = ($text === (function_exists('__') ? __('Views', 'onlygrow-analytics') : 'Views')) ? '' : $text;
    }
    foreach (['editor_panel', 'dashboard_widget', 'admin_bar_views'] as $flag) {
      if (array_key_exists($flag, $input)) {
        $values[$flag] = !empty($input[$flag]);
      }
    }
    $this->set($values + $this->addonSection('save', 'admin', $values, $input));
    return $this->admin();
  }

  public function viewsColumnText(): string {
    $text = (string) $this->get('views_column_text');
    return $text !== '' ? $text : (function_exists('__') ? __('Views', 'onlygrow-analytics') : 'Views');
  }

  public function roles(): array {
    if (!Og::isWordPress()) {
      return [];
    }
    $out = [];
    foreach (wp_roles()->roles as $slug => $role) {
      $out[] = ['value' => (string) $slug, 'label' => translate_user_role((string) $role['name']), 'desc' => (string) $slug];
    }
    return $out;
  }

  public function tracking(): array {
    $types = [];
    foreach ((array) $this->get('exclude_post_types') as $slug) {
      $types[$slug] = ['enabled' => true];
    }
    $ips = (array) $this->get('exclude_ips');
    $out = [
      'exclude_post_types' => (object) $types,
      'exclude_ips_input' => $this->get('exclude_ips_input') === 'list' ? 'list' : 'rows',
      'exclude_ips'       => array_map(fn ($ip) => ['ip' => $ip], $ips),
      'exclude_ips_list'  => implode("\n", $ips),
      'exclude_rules'     => implode("\n", (array) $this->get('exclude_rules')),
      'block_referrer_spam' => (bool) $this->get('block_referrer_spam'),
      'exclude_comment_spam' => (bool) $this->get('exclude_comment_spam'),
      'exclude_flagged'     => (bool) $this->get('exclude_flagged'),
      'bot_view_threshold'  => (int) $this->get('bot_view_threshold'),
      'count_logged_in'     => (bool) $this->get('count_logged_in'),
      'exclude_roles'       => (object) array_fill_keys(array_map('strval', (array) $this->get('exclude_roles')), ['enabled' => true]),
      'ignore_browser'      => (bool) $this->get('ignore_browser'),
    ];
    return $this->addonSection('load', 'tracking', $out);
  }

  private function addonSection(string $phase, string $section, array $values, array $input = []): array {
    if (!function_exists('apply_filters')) {
      return $phase === 'load' ? $values : [];
    }
    if ($phase === 'load') {
      $out = apply_filters('onlygrow_analytics_settings_load', $values, $section, $this);
      return is_array($out) ? $out + $values : $values;
    }
    $out = apply_filters('onlygrow_analytics_settings_save', [], $section, $input, $this);
    return is_array($out) ? array_diff_key($out, $values) : [];
  }

  private static function botThreshold(mixed $raw): int {
    if (!is_scalar($raw) || !preg_match('/^\s*\d{1,9}\s*$/', (string) $raw)) {
      return 300;
    }
    return min(100000, (int) $raw);
  }

  public function saveTracking(array $input): array {
    $this->collector();
    $validTypes = array_column($this->contentTypes(), 'value');
    $types = [];
    foreach ((array) ($input['exclude_post_types'] ?? []) as $slug => $item) {
      if (is_array($item) && !empty($item['enabled']) && in_array((string) $slug, $validTypes, true)) {
        $types[] = (string) $slug;
      }
    }
    $collector = \OnlygrowAnalytics\App\Analytics\Lib\Collector::class;
    $mode      = ($input['exclude_ips_input'] ?? '') === 'list' ? 'list' : 'rows';
    $raw       = $mode === 'list'
      ? preg_split('/[\s,]+/', (string) ($input['exclude_ips_list'] ?? ''), -1, PREG_SPLIT_NO_EMPTY)
      : array_map(fn ($row) => is_array($row) ? (string) ($row['ip'] ?? '') : (string) $row, (array) ($input['exclude_ips'] ?? []));
    [$ips, $dropped] = $this->ipRules($raw);
    $rules = [];
    foreach (preg_split('/\R/', (string) ($input['exclude_rules'] ?? '')) ?: [] as $rule) {
      $rule = trim(function_exists('sanitize_text_field') ? sanitize_text_field($rule) : $rule);
      if ($rule === '') {
        continue;
      }
      if ($collector::isRule($rule)) {
        $rules[] = $rule;
      } else {
        $dropped[] = mb_substr($rule, 0, 60);
      }
    }
    $validRoles = function_exists('wp_roles') ? array_keys(wp_roles()->roles) : [];
    $roles = [];
    foreach ((array) ($input['exclude_roles'] ?? []) as $slug => $item) {
      if (is_array($item) && !empty($item['enabled']) && in_array((string) $slug, $validRoles, true)) {
        $roles[] = (string) $slug;
      }
    }
    $own = [
      'count_logged_in'    => !empty($input['count_logged_in']),
      'exclude_roles'      => array_values(array_unique($roles)),
      'ignore_browser'     => !empty($input['ignore_browser']),
      'exclude_post_types' => array_values(array_unique($types)),
      'exclude_ips'       => array_slice(array_values(array_unique($ips)), 0, 200),
      'exclude_ips_input' => $mode,
      'exclude_rules'     => array_slice(array_values(array_unique($rules)), 0, 50),
      'block_referrer_spam' => !empty($input['block_referrer_spam']),
      'exclude_comment_spam' => !empty($input['exclude_comment_spam']),
      'exclude_flagged'     => !empty($input['exclude_flagged']),
      'bot_view_threshold'  => self::botThreshold($input['bot_view_threshold'] ?? 300),
    ];
    $this->set($own + $this->addonSection('save', 'tracking', $own, $input));
    $this->og->handler('analytics:comment-spam')->run();
    return $this->tracking() + ['dropped' => $dropped];
  }

  public function data(): array {
    $delete = (bool) $this->get('delete_on_uninstall');
    return [
      'delete_on_uninstall' => $delete,
      'uninstall_confirm'   => $delete ? self::UNINSTALL_PHRASE : '',
      'anonymize_ip'        => (bool) $this->get('anonymize_ip'),
    ];
  }

  public function saveData(array $input): array {
    $confirm = strtolower(trim((string) ($input['uninstall_confirm'] ?? '')));
    $wasAnon = (bool) $this->get('anonymize_ip');
    $anon    = !empty($input['anonymize_ip']);
    $this->set([
      'delete_on_uninstall' => !empty($input['delete_on_uninstall']) && $confirm === self::UNINSTALL_PHRASE,
      'anonymize_ip'        => $anon,
    ]);
    if ($anon && !$wasAnon) {
      $this->og->handler('analytics:anonymize')->start();
    } elseif (!$anon && $wasAnon) {
      $this->og->handler('analytics:anonymize')->forget();
    }
    return $this->data();
  }

  public function exportAll(): array {
    return [
      'ui'       => $this->ui(),
      'admin'    => $this->admin(),
      'tracking' => $this->tracking(),
      'data'     => ['anonymize_ip' => (bool) $this->get('anonymize_ip')],
      'track'    => ['ghost_mode' => (bool) $this->get('ghost_mode'), 'visitor_mode' => (string) $this->get('visitor_mode'),
                     'tracking_paused' => (bool) $this->get('tracking_paused')],
    ];
  }

  public function importAll(array $in, string $pluginFile = ''): array {
    $now  = fn (array $a): array => (array) json_decode((string) (function_exists('wp_json_encode') ? wp_json_encode($a) : json_encode($a)), true);
    $sec  = fn (string $k): ?array => isset($in[$k]) && is_array($in[$k]) ? $in[$k] : null;
    $done = [];
    if (($ui = $sec('ui')) !== null) {
      $schema = $this->uiSchema();
      $v = [];
      foreach (array_keys($schema['choices']) as $k) {
        $v[$k] = isset($ui[$k]) && is_scalar($ui[$k]) ? (string) $ui[$k] : (string) $this->get($k, $schema['defaults'][$k] ?? '');
      }
      foreach ($schema['flags'] as $k) {
        $v[$k] = array_key_exists($k, $ui) ? !empty($ui[$k]) : (bool) $this->get($k, $schema['defaults'][$k] ?? false);
      }
      $v['counter_text'] = isset($ui['counter_text']) && is_scalar($ui['counter_text']) ? (string) $ui['counter_text'] : (string) $this->get('counter_text');
      $v['counter_min']  = isset($ui['counter_min']) && is_scalar($ui['counter_min']) ? (int) $ui['counter_min'] : (int) $this->get('counter_min');
      $this->saveUi($v);
      $done[] = 'ui';
    }
    if (($a = $sec('admin')) !== null) {
      $a = array_replace($now($this->admin()), $a);
      $this->saveAdmin([
        'views_column'       => is_array($a['views_column'] ?? null) ? $a['views_column'] : [],
        'view_roles'         => is_array($a['view_roles'] ?? null) ? $a['view_roles'] : [],
        'views_column_label' => is_scalar($a['views_column_label'] ?? null) ? (string) $a['views_column_label'] : '',
        'views_column_text'  => is_scalar($a['views_column_text'] ?? null) ? (string) $a['views_column_text'] : '',
        'editor_panel'       => !empty($a['editor_panel']),
        'dashboard_widget'   => !empty($a['dashboard_widget']),
        'admin_bar_views'    => !empty($a['admin_bar_views']),
      ] + $a);
      $done[] = 'admin';
    }
    if (($t = $sec('tracking')) !== null) {
      $t = array_replace($now($this->tracking()), $t);
      $this->saveTracking([
        'exclude_post_types'  => is_array($t['exclude_post_types'] ?? null) ? $t['exclude_post_types'] : [],
        'exclude_ips_input'   => is_scalar($t['exclude_ips_input'] ?? null) ? (string) $t['exclude_ips_input'] : 'rows',
        'exclude_ips'         => is_array($t['exclude_ips'] ?? null) ? $t['exclude_ips'] : [],
        'exclude_ips_list'    => is_scalar($t['exclude_ips_list'] ?? null) ? (string) $t['exclude_ips_list'] : '',
        'exclude_rules'       => is_scalar($t['exclude_rules'] ?? null) ? (string) $t['exclude_rules'] : '',
        'block_referrer_spam' => !empty($t['block_referrer_spam']),
        'exclude_comment_spam' => !empty($t['exclude_comment_spam']),
        'exclude_flagged'     => !empty($t['exclude_flagged']),
        'bot_view_threshold'  => is_scalar($t['bot_view_threshold'] ?? null) ? $t['bot_view_threshold'] : 300,
        'count_logged_in'     => !empty($t['count_logged_in']),
        'exclude_roles'       => is_array($t['exclude_roles'] ?? null) ? $t['exclude_roles'] : [],
        'ignore_browser'      => !empty($t['ignore_browser']),
      ] + $t);
      $done[] = 'tracking';
    }
    if (($d = $sec('data')) !== null) {
      $del = (bool) $this->get('delete_on_uninstall');
      $this->saveData([
        'anonymize_ip'        => array_key_exists('anonymize_ip', $d) ? !empty($d['anonymize_ip']) : (bool) $this->get('anonymize_ip'),
        'delete_on_uninstall' => $del,
        'uninstall_confirm'   => $del ? self::UNINSTALL_PHRASE : '',
      ]);
      $done[] = 'data';
    }
    if (($k = $sec('track')) !== null) {
      $legacy = is_array($in['tracking'] ?? null) && array_key_exists('tracking_paused', $in['tracking']) ? !empty($in['tracking']['tracking_paused']) : null;
      $this->saveTrack([
        'ghost_mode'   => array_key_exists('ghost_mode', $k) ? !empty($k['ghost_mode']) : (bool) $this->get('ghost_mode'),
        'visitor_mode' => is_scalar($k['visitor_mode'] ?? null) ? (string) $k['visitor_mode'] : (string) $this->get('visitor_mode'),
        'tracking_paused' => array_key_exists('tracking_paused', $k) ? !empty($k['tracking_paused']) : ($legacy ?? (bool) $this->get('tracking_paused')),
      ], $pluginFile);
      $done[] = 'track';
    }
    return $done;
  }

  public function track(): array {
    return [
      'ghost_mode'   => (bool) $this->get('ghost_mode'),
      'visitor_mode' => (string) $this->get('visitor_mode'),
      'tracking_paused' => (bool) $this->get('tracking_paused'),
      'endpoint'   => Og::isWordPress() ? $this->og->helper('analytics:endpoint')->url() : '',
    ];
  }

  public function saveTrack(array $input, string $pluginFile = ''): array {
    $mode = (string) ($input['visitor_mode'] ?? '');
    $this->set([
      'ghost_mode'   => !empty($input['ghost_mode']),
      'visitor_mode' => in_array($mode, self::VISITOR_MODES, true) ? $mode : (string) self::DEFAULTS['visitor_mode'],
    ] + (array_key_exists('tracking_paused', $input) ? ['tracking_paused' => !empty($input['tracking_paused'])] : []));
    if (Og::isWordPress() && $pluginFile !== '') {
      $this->og->helper('analytics:ghost')->ensure($pluginFile);
    }
    $this->og->cache->forget('analytics:health');
    return $this->track();
  }

  public function ipRules(array $raw): array {
    $this->collector();
    $collector = \OnlygrowAnalytics\App\Analytics\Lib\Collector::class;
    $ips = $dropped = [];
    foreach ($raw as $rule) {
      $rule = trim((string) $rule);
      if ($rule === '') {
        continue;
      }
      if ($collector::isIpRule($rule)) {
        $ips[] = strtolower($rule);
      } else {
        $dropped[] = mb_substr($rule, 0, 60);
      }
    }
    return [$ips, $dropped];
  }

  public function visitorIp(array $server): string {
    $this->collector();
    return \OnlygrowAnalytics\App\Analytics\Lib\Collector::ip($server, (string) $this->get('dev_ip'));
  }

  private function collector(): void {
    require_once $this->og->appDir('extensions/analytics/lib/Collector.php');
  }

  public function set(array $values): array {
    $merged = array_replace($this->stored(), $values);
    foreach ($merged as $key => $value) {
      if (array_key_exists($key, self::DEFAULTS) && self::DEFAULTS[$key] === $value) {
        unset($merged[$key]);
      }
    }
    $json = (string) json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (Og::isWordPress()) {
      update_option($this->optionName(), $json, true);
    } else {
      $this->og->file->disk('storage')->put('analytics/settings.json', $json);
    }
    $this->stored = $merged;
    if (Og::isWordPress()) {
      $this->og->helper('analytics:endpoint')->ensure();
    }
    return $this->all();
  }

  public const DEFAULTS_PHRASE = 'restore defaults';

  public function restoreDefaults(): array {
    if (Og::isWordPress()) {
      update_option($this->optionName(), '{}', true);
    } else {
      $this->og->file->disk('storage')->put('analytics/settings.json', '{}');
    }
    $this->stored = [];
    if (Og::isWordPress()) {
      $this->og->helper('analytics:endpoint')->ensure();
    }
    $this->og->handler('analytics:comment-spam')->run();
    $this->og->cache->forget('analytics:health');
    return $this->all();
  }

  public function storedIp(string $ip): string {
    if ($ip === '' || !$this->get('anonymize_ip')) {
      return $ip;
    }
    $this->collector();
    return \OnlygrowAnalytics\App\Analytics\Lib\Collector::anonymizeIp($ip);
  }

  public function collectConfig(): array {
    return [
      'queue_dir'           => $this->og->storage('analytics/queue'),
      'traffic_mode'        => (string) $this->get('traffic_mode'),
      'track_url_params'    => (array) $this->get('track_url_params'),
      'click_ids'           => array_keys($this->og->helper('analytics:source')::CLICK_IDS),
      'exclude_ips'         => (array) $this->get('exclude_ips'),
      'exclude_user_agents' => (array) $this->get('exclude_user_agents'),
      'exclude_rules'       => (array) $this->get('exclude_rules'),
      'block_referrer_spam' => (bool) $this->get('block_referrer_spam'),
      'paused'              => (bool) $this->get('tracking_paused'),
      'spam_files'          => $this->og->handler('analytics:spam-list')->files(),
      'comment_spam_file'   => $this->get('exclude_comment_spam') ? $this->og->handler('analytics:comment-spam')->file() : '',
      'dev_ip'              => (string) $this->get('dev_ip'),
      'user_secret'         => $this->userSecret(),
    ];
  }

  public function userSecret(): string {
    if (!Og::isWordPress()) {
      return '';
    }
    $state  = $this->og->helper('analytics:state');
    $secret = (string) $state->get('secret', '');
    if ($secret === '') {
      $secret = wp_generate_password(40, false, false);
      $state->set('secret', $secret);
    }
    return $secret;
  }

  private function stored(): array {
    if ($this->stored === null) {
      $raw = Og::isWordPress()
        ? get_option($this->optionName(), '')
        : $this->og->file->disk('storage')->content('analytics/settings.json', '');
      $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
      $this->stored = is_array($data) ? $data : [];
    }
    return $this->stored;
  }

  private function optionName(): string {
    return str_replace('-', '_', $this->og->slug()) . '_settings';
  }
}

