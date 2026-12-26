<?php

defined('ABSPATH') || exit;

function onlygrow_analytics_changelog_badges(): array {
  return [
    'feature'  => __('Feature', 'onlygrow-analytics'),
    'new'      => __('New', 'onlygrow-analytics'),
    'added'    => __('Added', 'onlygrow-analytics'),
    'improved' => __('Improved', 'onlygrow-analytics'),
    'changed'  => __('Changed', 'onlygrow-analytics'),
    'compatibility' => __('Compatibility', 'onlygrow-analytics'),
    'fixed'    => __('Fixed', 'onlygrow-analytics'),
    'removed'  => __('Removed', 'onlygrow-analytics'),
    'security' => __('Security', 'onlygrow-analytics'),
    'pro'      => __('Pro', 'onlygrow-analytics'),
  ];
}

add_filter('plugins_api_result', static function ($res, $action) use ($instance) {
  if ($action !== 'plugin_information' || !is_object($res) || ($res->slug ?? '') !== $instance->slug() || empty($res->sections['changelog'])) {
    return $res;
  }
  $badges = onlygrow_analytics_changelog_badges();
  $html   = onlygrow_analytics_changelog_text((string) $res->sections['changelog']);
  $res->sections['changelog'] = preg_replace_callback('/\[\[\s*([a-z]+)\s*\]\]/i', static function (array $m) use ($badges): string {
    $key = strtolower($m[1]);
    return isset($badges[$key]) ? '<span class="og-cl og-cl-' . $key . '">' . esc_html($badges[$key]) . '</span>' : $m[0];
  }, $html);
  return $res;
}, 10, 2);

function onlygrow_analytics_changelog_text(string $html): string {
  $word = "[A-Z][\\w'’-]*";
  $seg  = "{$word}(?:\\s(?:{$word}|[\\/&]))*(?:\\s[a-z][\\w-]*(?=[.,;:)]|\\s*$))?";
  $menu = "/(?<![\\w>]){$seg}(?:\\s*(?:→|&rarr;)\\s*{$seg})+/u";
  $file = '/(?<![\w@\/.-])(?:\.(?:htaccess|htpasswd|user\.ini)|[\w-]+(?:\.[\w-]+)*\.(?:php|js|css|txt|json|xml|html?|csv|mmdb|log|ini|zip|svg))(?![\w-]|\.[\w])/u';
  $html  = (string) preg_replace('#<span\b[^>]*\bwp-exclude-emoji\b[^>]*>\s*(→|&rarr;|&\#8594;)\s*</span>#u', '→', $html);
  $parts = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
  $inCode = 0;
  foreach ($parts as $i => $part) {
    if ($part !== '' && $part[0] === '<') {
      $inCode += preg_match('#^<code\b#i', $part) ? 1 : (preg_match('#^</code>#i', $part) ? -1 : 0);
      continue;
    }
    if ($inCode > 0 || trim($part) === '') {
      continue;
    }
    $part = (string) preg_replace('/\(([^()<>]+)\)/u', '<em>($1)</em>', $part);
    $part = (string) preg_replace($file, '<code>$0</code>', $part);
    $parts[$i] = (string) preg_replace($menu, '<code>$0</code>', $part);
  }
  return implode('', $parts);
}

add_action('admin_enqueue_scripts', static function (string $hook) use ($instance) {
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: only decides whether to print a stylesheet on WordPress's own plugin details screen.
  $plugin = isset($_GET['plugin']) ? sanitize_key(wp_unslash($_GET['plugin'])) : '';
  if ($hook !== 'plugin-install.php' || $plugin !== $instance->slug()) {
    return;
  }
  wp_register_style('og-analytics-changelog', false, [], null);   // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- inline-only handle, nothing is downloaded.
  wp_enqueue_style('og-analytics-changelog');
  wp_add_inline_style('og-analytics-changelog',
    '.og-cl{display:inline-block;margin-right:6px;padding:0 4px;border:1px solid currentColor;border-radius:3px;'
    . 'background:transparent;font-size:9px;font-weight:600;line-height:1.6;text-align:center;text-transform:uppercase;'
    . 'letter-spacing:.04em;vertical-align:1px;color:#646970}'
    . '#section-changelog li{font-size:.97em;line-height:1.2;margin-bottom:10px}'
    . '#section-changelog li code{padding:1px 2px;background:#f2f2f2;font-size:.7rem}'
    . '#section-changelog li em{color:gray}'
    . '#plugin-information .section ul{list-style-type:none;margin-left:0}'
    . '.og-cl-new{color:#008a20}.og-cl-added{color:#2271b1}.og-cl-improved{color:#3858e9}.og-cl-changed{color:#7b46b8}'
    . '.og-cl-fixed{color:#a36b00}.og-cl-removed{color:#d63638}.og-cl-security{color:#8a2424}'
    . '.og-cl-feature{color:#b32d6e;font-weight:700}.og-cl-compatibility{color:#00768a}'
    . '.og-cl-pro{margin:0 0 0 6px;color:#1d2327}');
});

