<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;
use Throwable;

final class NoticesHelper implements OgAware {
  use OgAwareTrait;

  private const LOG   = ['layer' => 'framework', 'module' => 'notices'];
  public const ID     = '/^[a-z0-9][a-z0-9._-]{0,80}$/';
  public const TYPES  = ['info', 'success', 'warning', 'error'];
  public const ACTIONS = ['dismiss' => 'dismissed', 'done' => 'done'];

  public function definitions(): array {
    $defs = (array) $this->og->config('notices', []);
    if (Og::isWordPress()) {
      $filtered = apply_filters($this->prefix() . '_notices', $defs);   // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- el nombre lleva el prefijo del slug del plugin
      $defs     = is_array($filtered) ? $filtered : $defs;
    }
    $out = [];
    foreach ($defs as $id => $d) {
      if (is_string($id) && preg_match(self::ID, $id) && is_array($d)) {
        $out[$id] = $d;
      }
    }
    return $out;
  }

  public function pending(array $ctx = []): array {
    $uid = $this->userId();
    if (!$uid) {
      return [];
    }
    $defs  = $this->definitions();
    $user  = $this->prune($this->read('user', $uid), $defs);
    $site  = $this->prune($this->read('site', 0), $defs);
    $now   = time();
    $dirty = $user['changed'];
    $siteDirty = $site['changed'];
    $user  = $user['data'];
    $site  = $site['data'];
    $out   = [];
    foreach ($defs as $id => $d) {
      if (!$this->visible($d, $ctx) || $this->blocked($d, $user)) {
        continue;
      }
      $scope = ($d['scope'] ?? 'user') === 'site' ? 'site' : 'user';
      $rec   = $scope === 'site' ? ($site[$id] ?? []) : ($user[$id] ?? []);
      $again = (int) ($d['again'] ?? 0);
      if (!empty($rec['dismissed']) && empty($rec['done']) && $again > 0 && $now - (int) $rec['dismissed'] >= $again * 86400) {
        unset($rec['dismissed']);
        if ($scope === 'site') {
          $site[$id] = $rec;
          $siteDirty = true;
        } else {
          $user[$id] = $rec;
          $dirty     = true;
        }
      }
      if (!empty($rec['dismissed']) || !empty($rec['done'])) {
        continue;
      }
      if (empty($user[$id]['seen'])) {
        $user[$id] = ($user[$id] ?? []) + ['seen' => $now];
        $dirty     = true;
      }
      $out[] = $this->node($id, $d);
    }
    if ($dirty) {
      $this->write('user', $uid, $user);
    }
    if ($siteDirty) {
      $this->write('site', 0, $site);
    }
    return $out;
  }

  public function mark(string $id, string $action): bool {
    $uid  = $this->userId();
    $defs = $this->definitions();
    if (!$uid || !isset($defs[$id], self::ACTIONS[$action]) || !$this->roleAllowed((array) ($defs[$id]['roles'] ?? ['administrator']))) {
      return false;
    }
    $scope    = ($defs[$id]['scope'] ?? 'user') === 'site' ? 'site' : 'user';
    $owner    = $scope === 'site' ? 0 : $uid;
    $data     = $this->read($scope, $owner);
    $data[$id] = ($data[$id] ?? []);
    $data[$id][self::ACTIONS[$action]] = time();
    $this->write($scope, $owner, $data);
    return true;
  }

  private function visible(array $d, array $ctx): bool {
    $today = gmdate('Y-m-d');
    if (!empty($d['from']) && $today < (string) $d['from']) {
      return false;
    }
    if ($this->expired($d)) {
      return false;
    }
    $version = (string) ($ctx['version'] ?? '');
    $since   = (string) ($d['since'] ?? '');
    if ($since !== '' && $version !== '' && version_compare($version, $since, '<')) {
      return false;
    }
    if (($d['for'] ?? 'all') === 'installs') {
      $installed = (string) ($ctx['installed'] ?? '');
      $ref       = $since !== '' ? $since : $version;
      if ($installed === '' || $installed === '0' || $ref === '' || version_compare($installed, $ref, '<')) {
        return false;
      }
    }
    if (($d['for'] ?? 'all') === 'updates') {
      $installed = (string) ($ctx['installed'] ?? '');
      $ref       = $since !== '' ? $since : $version;
      if ($installed === '' || $ref === '' || version_compare($installed, $ref, '>=')) {
        return false;
      }
    }
    if (isset($d['days']) && !$this->inDays($d['days'], $ctx['installed_at'] ?? null)) {
      return false;
    }
    if (!empty($d['consent']) && !$this->consentOpen((int) ($d['again'] ?? 0))) {
      return false;
    }
    return $this->roleAllowed((array) ($d['roles'] ?? ['administrator']));
  }

  private function consentOpen(int $again): bool {
    if (!class_exists('OgWp', false) || !\Og::isWordPress()) {
      return false;
    }
    $c = \OgWp::consent();
    if (($c['state'] ?? '') === 'yes') {
      return false;
    }
    if (($c['state'] ?? '') === 'no' && $again > 0) {
      $at = (int) strtotime(((string) ($c['at'] ?? '')) . ' UTC');
      return $at <= 0 || time() - $at >= $again * 86400;
    }
    return true;
  }

  private function inDays($days, $at): bool {
    $ts = is_numeric($at) ? (int) $at : (is_string($at) && $at !== '' ? (int) strtotime($at . ' UTC') : 0);
    if ($ts <= 0) {
      return false;
    }
    $day = intdiv(max(0, time() - $ts), 86400);
    [$min, $max] = is_array($days) ? array_values($days + [0, null]) : [$days, null];
    return $day >= (int) $min && ($max === null || $day <= (int) $max);
  }

  private function blocked(array $d, array $user): bool {
    foreach ((array) ($d['unless'] ?? []) as $other) {
      if (!empty($user[(string) $other]['done'])) {
        return true;
      }
    }
    return false;
  }

  private function expired(array $d): bool {
    return !empty($d['until']) && gmdate('Y-m-d') > (string) $d['until'];
  }

  private function roleAllowed(array $roles): bool {
    if (in_array('all', $roles, true)) {
      return true;
    }
    $user = $this->og->auth->user() ?? [];
    $mine = array_map('strval', (array) ($user['roles'] ?? (isset($user['role']) ? [$user['role']] : [])));
    if (in_array('admin', $mine, true)) {
      $mine[] = 'administrator';
    }
    return (bool) array_intersect($roles, $mine);
  }

  private function prune(array $data, array $defs): array {
    $keep = array_filter($data, fn ($rec, $id) => isset($defs[$id]) && !$this->expired($defs[$id]), ARRAY_FILTER_USE_BOTH);
    return ['data' => $keep, 'changed' => count($keep) !== count($data)];
  }

  private function node(string $id, array $d): array {
    $node = ['id' => $id, 'notice' => in_array($d['notice'] ?? '', self::TYPES, true) ? $d['notice'] : 'info',
      'dismissible' => (bool) ($d['dismissible'] ?? true), 'remember' => true, 'order' => (int) ($d['order'] ?? 10)];
    if (!empty($d['consent'])) {
      $node['consent'] = true;
    }
    foreach (['title', 'text'] as $k) {
      if (isset($d[$k])) {
        $node[$k] = (string) $d[$k];
      }
    }
    $buttons = [];
    foreach ((array) ($d['buttons'] ?? []) as $b) {
      if (is_array($b) && !empty($b['label'])) {
        $b = array_intersect_key($b, array_flip(['label', 'href', 'target', 'primary', 'done', 'dismiss', 'close']));
        if (isset($b['href'])) {
          $b['href'] = $this->href((string) $b['href']);
        }
        $buttons[] = $b;
      }
    }
    if ($buttons) {
      $node['buttons'] = $buttons;
    }
    if (isset($d['wizard']) && is_array($d['wizard'])) {
      $node['wizard'] = $this->wizard($d['wizard']);
    }
    return $node;
  }

  private function wizard(array $w): array {
    $link  = static fn ($b) => is_array($b) && !empty($b['label']) ? array_map('strval', array_intersect_key($b, array_flip(['label', 'href', 'target']))) : null;
    $steps = [];
    foreach ((array) ($w['steps'] ?? []) as $s) {
      $consent = is_array($s) && !empty($s['consent']);
      if (!is_array($s) || (empty($s['title']) && !$consent)) {
        continue;
      }
      $step = array_map('strval', array_intersect_key($s, array_flip(['image', 'image_alt', 'title', 'text', 'quote'])));
      if ($consent) {
        $step['consent'] = true;
        if (!empty($s['upgrade'])) {
          $step['upgrade'] = true;
        }
      }
      if (isset($s['when']) && is_string($s['when']) && preg_match('/^[a-z0-9_]{1,40}$/', $s['when'])) {
        $step['when'] = $s['when'];
      }
      foreach (['params', 'by_type'] as $k) {
        if (!empty($s[$k]) && is_array($s[$k])) {
          $step[$k] = array_map('strval', array_filter($s[$k], 'is_scalar'));
        }
      }
      if (!empty($s['points']) && is_array($s['points'])) {
        $step['points'] = array_values(array_map('strval', array_filter($s['points'], 'is_scalar')));
      }
      foreach (['button', 'later'] as $k) {
        if ($b = $link($s[$k] ?? null)) {
          $step[$k] = $b;
        }
      }
      if (!empty($s['table']) && is_array($s['table'])) {
        $cols = array_slice(array_values(array_map('strval', array_filter((array) ($s['table']['columns'] ?? []), 'is_scalar'))), 0, 4);
        $rows = [];
        foreach ((array) ($s['table']['rows'] ?? []) as $r) {
          if (is_array($r) && !empty($r['label'])) {
            $cells  = array_slice(array_values((array) ($r['cells'] ?? [])), 0, count($cols));
            $rows[] = ['label' => (string) $r['label'], 'cells' => array_map(static fn ($c) => in_array($c, ['yes', 'partial', 'no'], true) ? $c : 'no', $cells)];
          }
        }
        if ($cols && $rows) {
          $step['table'] = ['columns' => $cols, 'rows' => $rows, 'note' => (string) ($s['table']['note'] ?? '')];
        }
      }
      $steps[] = $step;
    }
    $where = isset($w['where']) && is_string($w['where']) && preg_match('/^[a-z0-9_]{1,30}$/', $w['where']) ? $w['where'] : 'wizard';
    return ['skip' => (bool) ($w['skip'] ?? false), 'where' => $where, 'steps' => $steps];
  }

  private function href(string $href): string {
    $base = 'https://wordpress.org/support/plugin/' . rawurlencode($this->og->slug()) . '/';
    return strtr($href, ['{wporg_review}' => $base . 'reviews/#new-post', '{wporg_support}' => $base]);
  }

  private function key(): string {
    return $this->prefix() . '_notices';
  }

  private function prefix(): string {
    return str_replace('-', '_', $this->og->slug());
  }

  private function userId(): int {
    return (int) ($this->og->auth->id() ?? 0);
  }

  private function read(string $scope, int $uid): array {
    try {
      if (Og::isWordPress()) {
        $raw = $scope === 'site' ? get_option($this->key(), '') : get_user_meta($uid, $this->key(), true);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($data) ? $data : [];
      }
      $data = $this->og->options($this->og->slug())->get('notices', [], $uid);
      return is_array($data) ? $data : [];
    } catch (Throwable $e) {
      return [];
    }
  }

  private function write(string $scope, int $uid, array $data): void {
    try {
      if (Og::isWordPress()) {
        $json = (string) wp_json_encode($data);
        if ($scope === 'site') {
          update_option($this->key(), $json, false);
        } else {
          update_user_meta($uid, $this->key(), $json);
        }
        return;
      }
      $this->og->options($this->og->slug())->set('notices', $data, $uid);
    } catch (Throwable $e) {
      $this->og->log->warning('notices: no se pudo guardar', ['error' => $e->getMessage()], self::LOG);
    }
  }
}

