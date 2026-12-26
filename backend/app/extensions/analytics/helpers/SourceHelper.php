<?php
namespace OnlygrowAnalytics\App\Analytics\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class SourceHelper implements OgAware {
  use OgAwareTrait;

  public const SEARCH = '^(www\.)?google\.[a-z.]+$|(^|\.)bing\.com$|(^|\.)duckduckgo\.com$|(^|\.)search\.yahoo\.com$|^(www\.)?yahoo\.[a-z.]+$|(^|\.)ecosia\.org$|^search\.brave\.com$|(^|\.)yandex\.[a-z.]+$|(^|\.)baidu\.com$|(^|\.)naver\.com$|(^|\.)seznam\.cz$|(^|\.)qwant\.com$|(^|\.)startpage\.com$';

  public const SOCIAL = '(^|\.)(facebook\.com|fb\.com|fb\.me|messenger\.com|instagram\.com|x\.com|twitter\.com|t\.co|linkedin\.com|lnkd\.in|youtube\.com|youtu\.be|tiktok\.com|pinterest\.[a-z.]+|reddit\.com|whatsapp\.com|wa\.me|t\.me|telegram\.org|threads\.net|bsky\.app|mastodon\.social|vk\.com|quora\.com)$';

  public const SOCIAL_UTM = '^(facebook|fb|instagram|ig|meta|twitter|x|linkedin|youtube|tiktok|pinterest|reddit|whatsapp|telegram|threads)$';

  public const AI = '(^|\.)(chatgpt\.com|chat\.openai\.com|perplexity\.ai|claude\.ai|gemini\.google\.com|bard\.google\.com|copilot\.microsoft\.com|copilot\.cloud\.microsoft|chat\.deepseek\.com|chat\.mistral\.ai|grok\.com|meta\.ai|poe\.com|phind\.com|chat\.qwen\.ai|kimi\.com|duck\.ai)$';

  public const AI_UTM = '^(chatgpt(\.com)?|openai|perplexity(\.ai)?|claude(\.ai)?|gemini|copilot(\.com)?|deepseek|mistral|grok|meta\.ai)$';

  public const SEARCH_UTM = '^(google|adwords|bing|yahoo|duckduckgo|baidu|yandex|ecosia)$';

  public const CLICK_IDS = [
    'gclid'     => ['paid_search', 'Google'],
    'gbraid'    => ['paid_search', 'Google'],
    'wbraid'    => ['paid_search', 'Google'],
    'dclid'     => ['paid_search', 'Google'],
    'gad_source'=> ['paid_search', 'Google'],
    'msclkid'   => ['paid_search', 'Bing'],
    'yclid'     => ['paid_search', 'Yandex'],
    'ttclid'    => ['paid_social', 'TikTok'],
    'twclid'    => ['paid_social', 'X (Twitter)'],
    'li_fat_id' => ['paid_social', 'LinkedIn'],
    'rdt_cid'   => ['paid_social', 'Reddit'],
    'ScCid'     => ['paid_social', 'Snapchat'],
    'epik'      => ['paid_social', 'Pinterest'],
    'oppref'    => ['paid_ai', 'ChatGPT'],
    'sccid'     => ['paid_social', 'Snapchat'],
    'snap_cid'  => ['paid_social', 'Snapchat'],
    'pin_cid'   => ['paid_social', 'Pinterest'],
    'mc_cid'    => ['email', 'Mailchimp'],
    'mc_eid'    => ['email', 'Mailchimp'],
  ];

  public const PAID_MEDIUM = '^(.*cp.*|ppc|retargeting|paid.*)$';

  public const SOURCES = [
    'Gemini'      => ['googlegemini', '^gemini\.google\.com$', ['gemini']],
    'Google'      => ['google', '^(www\.)?google\.[a-z.]+$', ['google', 'adwords']],
    'Bing'        => [null, '(^|\.)bing\.com$', ['bing']],
    'DuckDuckGo'  => ['duckduckgo', '(^|\.)duckduckgo\.com$', ['duckduckgo']],
    'Yahoo!'      => [null, '(^|\.)yahoo\.[a-z.]+$', ['yahoo']],
    'Ecosia'      => ['ecosia', '(^|\.)ecosia\.org$', ['ecosia']],
    'Brave'       => ['brave', '^search\.brave\.com$', ['brave']],
    'Yandex'      => [null, '(^|\.)yandex\.[a-z.]+$', ['yandex']],
    'Baidu'       => ['baidu', '(^|\.)baidu\.com$', ['baidu']],
    'Facebook'    => ['facebook', '(^|\.)(facebook\.com|fb\.com|fb\.me|messenger\.com)$', ['facebook', 'fb', 'meta']],
    'Instagram'   => ['instagram', '(^|\.)instagram\.com$', ['instagram', 'ig']],
    'X (Twitter)' => ['x', '(^|\.)(x\.com|twitter\.com|t\.co)$', ['x', 'twitter']],
    'LinkedIn'    => [null, '(^|\.)(linkedin\.com|lnkd\.in)$', ['linkedin']],
    'YouTube'     => ['youtube', '(^|\.)(youtube\.com|youtu\.be)$', ['youtube']],
    'TikTok'      => ['tiktok', '(^|\.)tiktok\.com$', ['tiktok']],
    'Pinterest'   => ['pinterest', '(^|\.)pinterest\.[a-z.]+$', ['pinterest']],
    'Reddit'      => ['reddit', '(^|\.)reddit\.com$', ['reddit']],
    'WhatsApp'    => ['whatsapp', '(^|\.)(whatsapp\.com|wa\.me)$', ['whatsapp']],
    'Telegram'    => ['telegram', '(^|\.)(t\.me|telegram\.org)$', ['telegram']],
    'Threads'     => ['threads', '(^|\.)threads\.net$', ['threads']],
    'ChatGPT'     => [null, '(^|\.)(chatgpt\.com|chat\.openai\.com)$', ['chatgpt', 'chatgpt.com', 'openai']],
    'Perplexity'  => ['perplexity', '(^|\.)perplexity\.ai$', ['perplexity', 'perplexity.ai']],
    'Claude'      => ['claude', '(^|\.)claude\.ai$', ['claude', 'claude.ai']],
    'Copilot'     => [null, '^copilot\.(microsoft\.com|cloud\.microsoft)$', ['copilot', 'copilot.com']],
    'DeepSeek'    => [null, '^chat\.deepseek\.com$', ['deepseek']],
    'Le Chat'     => [null, '^chat\.mistral\.ai$', ['mistral']],
    'Grok'        => [null, '(^|\.)grok\.com$', ['grok']],
    'Meta AI'     => [null, '(^|\.)meta\.ai$', ['meta.ai']],
    'GitHub'      => ['github', '(^|\.)github\.com$', ['github']],
  ];

  public const APPS = [
    'Gmail'       => ['gmail', '^com\.google\.android\.gm$|^422689480$', 'email'],
    'Outlook'     => [null, '^com\.microsoft\.office\.outlook$|^951937596$', 'email'],
    'Google'      => ['google', '^com\.google\.android\.(googlequicksearchbox|gsa)$|^284815942$', 'search'],
    'Facebook'    => ['facebook', '^(com\.facebook\.(katana|lite|orca)|m\.facebook\.com)$|^284882215$|^454638411$', 'social'],
    'Instagram'   => ['instagram', '^com\.instagram\.android$|^389801252$', 'social'],
    'Threads'     => ['threads', '^com\.instagram\.barcelona$|^6446901002$', 'social'],
    'X (Twitter)' => ['x', '^com\.twitter\.android$|^333903271$', 'social'],
    'LinkedIn'    => [null, '^com\.linkedin\.android$|^288429040$', 'social'],
    'YouTube'     => ['youtube', '^com\.google\.android\.youtube$|^544007664$', 'social'],
    'TikTok'      => ['tiktok', '^(com\.zhiliaoapp\.musically|com\.ss\.android\.ugc\.trill)$|^835599320$', 'social'],
    'Pinterest'   => ['pinterest', '^com\.pinterest$|^429047995$', 'social'],
    'Reddit'      => ['reddit', '^com\.reddit\.frontpage$|^1064216828$', 'social'],
    'WhatsApp'    => ['whatsapp', '^com\.whatsapp(\.w4b)?$|^310633997$', 'social'],
    'Telegram'    => ['telegram', '^org\.telegram\.messenger$|^686449807$', 'social'],
    'Slack'       => [null, '^com\.slack$|^618783545$', 'social'],
  ];

  public const APP_PREFIX = 'app:';

  public const MONO = ['x', 'tiktok', 'threads', 'github'];

  public function ai(): string {
    $extra = $this->og->handler('analytics:sources-list')->ai();
    return $extra ? self::AI . '|(^|\\.)(' . implode('|', array_map(static fn ($d) => str_replace('.', '\\.', $d), $extra)) . ')$' : self::AI;
  }

  public function channelSql(): array {
    $src    = "LOWER(COALESCE(s.utm_source, ''))";
    $med    = "LOWER(COALESCE(s.utm_medium, ''))";
    $host   = "(CASE WHEN {$src} = '' AND {$med} = '' THEN LOWER(COALESCE(r.domain, '')) ELSE '' END)";
    $paid   = "({$med} REGEXP ?)";
    $search = "({$host} REGEXP ? OR {$src} REGEXP ?)";
    $social = "({$host} REGEXP ? OR {$src} REGEXP ?)";
    $ai     = "({$host} REGEXP ? OR {$src} REGEXP ?)";
    $sql = "CASE
      WHEN {$this->clickSql('paid_search')} THEN 'paid_search'
      WHEN {$this->clickSql('paid_social')} THEN 'paid_social'
      WHEN {$this->clickSql('paid_ai')} THEN 'paid_ai'
      WHEN {$this->clickSql('email')} THEN 'email'
      WHEN s.referrer_id IS NULL AND {$src} = '' AND {$med} = '' THEN 'direct'
      WHEN {$paid} AND {$search} THEN 'paid_search'
      WHEN {$paid} AND {$ai} THEN 'paid_ai'
      WHEN {$host} REGEXP ? OR ({$src} REGEXP ? AND {$med} IN ('', 'referral')) THEN 'ai_assistants'
      WHEN {$host} REGEXP ? OR {$med} = 'organic' THEN 'organic_search'
      WHEN {$paid} AND {$social} THEN 'paid_social'
      WHEN {$host} REGEXP ? OR {$med} IN ('social', 'social-network', 'social-media', 'sm') THEN 'organic_social'
      WHEN {$host} REGEXP ? OR {$med} IN ('email', 'e-mail', 'e_mail', 'newsletter') OR {$src} IN ('email', 'newsletter') THEN 'email'
      WHEN {$med} IN ('affiliate', 'affiliates') THEN 'affiliates'
      WHEN {$med} REGEXP ? THEN 'paid_other'
      WHEN s.referrer_id IS NOT NULL THEN 'referral'
      ELSE 'unassigned' END";
    $searchHost = self::SEARCH . '|' . $this->appHosts('search');
    $socialHost = self::SOCIAL . '|' . $this->appHosts('social');
    $params = [
      self::PAID_MEDIUM, $searchHost, self::SEARCH_UTM,
      self::PAID_MEDIUM, $this->ai(), self::AI_UTM,
      $this->ai(), self::AI_UTM,
      $searchHost,
      self::PAID_MEDIUM, $socialHost, self::SOCIAL_UTM,
      $socialHost,
      $this->appHosts('email'),
      self::PAID_MEDIUM,
    ];
    return [$sql, $params];
  }

  private function clickSql(string $channel, ?string $source = null): string {
    $paths = [];
    foreach (self::CLICK_IDS as $id => [$ch, $name]) {
      if ($ch === $channel && ($source === null || $name === $source)) {
        $paths[] = "'$.{$id}'";
      }
    }
    return $paths ? "JSON_CONTAINS_PATH(COALESCE(s.entry_params, '{}'), 'one', " . implode(', ', $paths) . ')' : '0';
  }

  private function appHosts(string $channel): string {
    $patterns = [];
    foreach (self::APPS as [, $pattern, $ch]) {
      if ($ch === $channel) {
        $patterns[] = $pattern;
      }
    }
    return implode('|', $patterns);
  }

  public function sourceSql(): array {
    $host = "LOWER(COALESCE(r.domain, ''))";
    $src  = "LOWER(COALESCE(s.utm_source, ''))";
    $app  = "(r.full_url LIKE 'android-app://%' OR r.full_url LIKE 'ios-app://%')";
    $when = [];
    $params = [];
    $byName = [];
    foreach (self::CLICK_IDS as [$ch, $name]) {
      $byName[$name][$ch] = true;
    }
    foreach ($byName as $name => $channels) {
      $any = implode(' OR ', array_map(fn ($ch) => $this->clickSql($ch, $name), array_keys($channels)));
      $when[] = "WHEN {$src} = '' AND ({$any}) THEN ?";
      $params[] = $name;
    }
    foreach (self::APPS as $name => [, $pattern]) {
      $when[] = "WHEN {$src} = '' AND {$app} AND {$host} REGEXP ? THEN ?";
      $params[] = $pattern;
      $params[] = self::APP_PREFIX . $name;
    }
    foreach (self::SOURCES as $name => [, $pattern, $utm]) {
      $in = implode(', ', array_fill(0, count($utm), '?'));
      $when[] = "WHEN {$src} IN ({$in}) OR ({$src} = '' AND {$host} REGEXP ?) THEN ?";
      array_push($params, ...$utm);
      $params[] = $pattern;
      $params[] = $name;
    }
    $sql = "CASE " . implode("\n      ", $when) . "
      WHEN {$src} = '' AND {$app} THEN CONCAT('" . self::APP_PREFIX . "', {$host})
      WHEN {$src} <> '' THEN {$src}
      WHEN s.referrer_id IS NULL THEN ''
      ELSE TRIM(LEADING 'www.' FROM {$host}) END";
    return [$sql, $params];
  }

  public function icon(string $source): ?string {
    if ($this->isApp($source)) {
      $name = substr($source, strlen(self::APP_PREFIX));
      return self::APPS[$name][0] ?? null;
    }
    return self::SOURCES[$source][0] ?? null;
  }

  public function isApp(string $source): bool {
    return str_starts_with($source, self::APP_PREFIX);
  }
}

