<?php
namespace OnlygrowAnalytics\App\Analytics\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class DeviceHelper implements OgAware {
  use OgAwareTrait;

  private const PREFIX = '(?:^|[^A-Z0-9_-]|[^A-Z0-9-]_|sprd-|MZ-)';
  private const RULE_PREFIX = '(?:^|[^A-Z_-])';
  private const TV_FRAGMENT      = 'Andr0id|(?:Android(?: UHD)?|Google) TV|\(lite\) TV|BRAVIA|Firebolt| TV$';
  private const TABLET_FRAGMENT  = 'Android( [.0-9]+)?; Tablet;|Tablet(?! PC)|.*\-tablet$|Opera Tablet';
  private const MOBILE_FRAGMENT  = 'Android( [.0-9]+)?; Mobile;|.*\-mobile$';
  private const DESKTOP_FRAGMENT = '(?:Desktop|PC)(?: (x(?:32|64)|WOW64))?;';
  private const BOT_WORDS = 'bot(?![a-z])|crawler|spider|crawling';
  private const VR_FRAGMENT = 'Android( [.0-9]+)?; Mobile VR;| VR ';

  private array|null|false $list = null;
  private array $memo = [];
  private const BLOCK = 25;
  private array $blocks = [];

  public const ICON_DIRS = ['browsers' => 'browsers', 'os' => 'os'];

  private array $icons = [];

  public function icon(string $dir, string $name): array {
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    $key  = $dir . '|' . $slug;
    if (!isset($this->icons[$key])) {
      $file = rtrim($dir, '/') . '/' . $slug . '.svg';
      $this->icons[$key] = $slug !== '' && is_file($file)
        ? [$slug, str_contains((string) file_get_contents($file, false, null, 0, 200), 'fill="#000000"')]
        : [null, false];
    }
    return $this->icons[$key];
  }

  public function detect(string $ua, int $touch = 0, string $hints = '', string $hx = ''): array {
    $key = md5($ua . '|' . $touch . '|' . $hints . '|' . $hx);
    if (isset($this->memo[$key])) {
      return $this->memo[$key];
    }
    [$model, $pv, $ff] = $this->highEntropy($hx);
    $r = $this->fromUa($ua === '' ? '' : $this->restore($ua, $model, $pv), $touch, $hints, $model !== '');
    return $this->memo[$key] = $this->withHints($r, $model, $pv, $ff);
  }

  private function highEntropy(string $hx): array {
    if ($hx === '') {
      return ['', '', []];
    }
    $p = explode('|', $hx) + ['', '', ''];
    return [trim($p[0]), trim($p[1]), $p[2] !== '' ? explode(',', $p[2]) : []];
  }

  private function restore(string $ua, string $model, string $pv): string {
    if ($model === '') {
      return $ua;
    }
    if (preg_match('/Android 10[.\d]*; K(?: Build\/|[;)])/i', $ua)) {
      $ua = (string) preg_replace('/Android 10[.\d]*; K/i', 'Android ' . ($pv !== '' ? self::shortVersion($pv) : '10') . '; ' . $model, $ua, 1);
    }
    if (stripos($ua, 'X11; Linux x86_64') !== false) {
      $ua = str_ireplace('X11; Linux x86_64', 'X11; Linux x86_64; ' . $model, $ua);
    }
    return $ua;
  }

  private function withHints(array $r, string $model, string $pv, array $ff): array {
    $r['model'] ??= $model !== '' ? $model : null;
    if ($pv !== '') {
      $major = (int) $pv;
      if ($r['os'] === 'Windows' && $major >= 1) {
        $r['os_version'] = $major >= 13 ? '11' : '10';
      } elseif (in_array($r['os'], ['Android', 'macOS'], true)) {
        $r['os_version'] = self::shortVersion($pv);
      }
    }
    if ($r['type'] !== 'Bot') {
      if (in_array('XR', $ff, true) || in_array('Watch', $ff, true)) {
        $r['type'] = 'Wearable';
      } elseif (in_array('Automotive', $ff, true)) {
        $r['type'] = 'Car';
      } elseif (in_array('Tablet', $ff, true) && in_array($r['type'], ['Mobile', 'Desktop', 'Unknown'], true) && $r['os'] === 'Android') {
        $r['type'] = 'Tablet';
      }
    }
    return $r;
  }

  private static function shortVersion(string $v): string {
    return substr((string) preg_replace('/(?:\.0+)+$/', '', $v), 0, 20);
  }

  private function skipDevices(string $ua, bool $hasModel): bool {
    if ($hasModel) {
      return false;
    }
    if (preg_match('~Android (?:1[0-7][.\d]*; (?:K(?: Build/|[;)])|[A-Za-z0-9]{10}; U;.+)|1[0-7]\)) AppleWebKit~i', $ua)
      && stripos($ua, 'Telegram-Android/') === false) {
      return true;
    }
    return $this->match('(?:Windows (?:NT|IoT)|X11; Linux x86_64)', $ua) !== null
      && $this->match('CE-HTML| Mozilla/|Andr[o0]id|Tablet|Mobile|iPhone|Windows Phone|ricoh|OculusBrowser|PicoBrowser|Lenovo|compatible; MSIE|Trident/|Tesla/|XBOX|FBMD/|ARM; ?([^)]+)|Steam', $ua) === null;
  }

  private function fromUa(string $ua, int $touch, string $hints, bool $hasModel = false): array {
    $list = $this->list();
    if ($ua === '' || !$list) {
      return ['type' => $this->type($ua, $touch), 'brand' => null, 'model' => null, 'browser' => $ua === '' ? 'Unknown' : $this->browser($ua),
              'browser_version' => null, 'engine' => null, 'os' => $ua === '' ? 'Unknown' : $this->os($ua, $touch), 'os_version' => null, 'list' => null];
    }

    $browser = ['Unknown', null, null];
    if (($hit = $this->first('b', $list['browsers'], $ua)) !== null) {
      [$b, $m] = $hit;
      $ver     = $this->version((string) ($b[2] ?? ''), $m);
      $engine  = ((string) ($b[3] ?? '')) ?: null;
      foreach ((array) ($b[4] ?? []) as [$from, $eng]) {
        if ($ver !== null && version_compare($ver, (string) $from, '>=')) {
          $engine = (string) $eng;
        }
      }
      $browser = [(string) $b[1], $ver, $engine];
    }
    if ($browser[0] === 'Chrome' && $hints !== '' && stripos($hints, '"Brave"') !== false) {
      $browser[0] = 'Brave';
    }

    $os = ['Unknown', null, false];
    if (($hit = $this->first('o', $list['os'], $ua)) !== null) {
      [$o, $m] = $hit;
      $ver  = $this->version((string) ($o[2] ?? ''), $m);
      $name = (string) $o[1];
      foreach ((array) ($o[3] ?? []) as $v) {
        if (($vm = $this->match((string) $v[0], $ua)) !== null) {
          $ver  = $this->version((string) $v[1], $vm);
          $name = ((string) ($v[2] ?? '')) ?: $name;
          break;
        }
      }
      if (str_contains($name, '$')) {
        $name = (string) ($this->version($name, $m) ?? 'Unknown');
      }
      $os = [$name, $ver, !empty($o[4])];
    }

    [$type, $brand, $model] = [null, null, null];
    if (!$this->skipDevices($ua, $hasModel)) {
      foreach ($list['devices'] as $gi => $g) {
        if (!empty($g['require']) && $this->match((string) $g['require'], $ua) === null) {
          continue;
        }
        if (($hit = $this->first('d' . $gi, (array) $g['brands'], $ua)) !== null) {
          [$b, $bm, $bi] = $hit;
          $type  = $b[2] ?? null;
          $brand = (string) $b[1] !== 'Unknown' ? (string) $b[1] : null;
          $model = $this->modelName((string) ($b[4] ?? ''), $bm);
          foreach ((array) ($b[3] ?? []) as $ri => $mt) {
            if ($this->match((string) $mt[0], $ua) !== null) {
              $type = $mt[1] ?? null;
              if (($mh = $this->first("m{$gi}.{$bi}.{$ri}", (array) ($mt[2] ?? []), $ua)) !== null) {
                $model = $this->modelName((string) $mh[0][1], $mh[1]);
                $brand = !empty($mh[0][2]) ? (string) $mh[0][2] : $brand;
              }
              break;
            }
          }
          $type ??= $g['type'] ?? null;
          break;
        }
        if (!empty($g['require']) && !empty($g['type'])) {
          $type = (string) $g['type'];
          break;
        }
      }
    }
    $type = $this->rules($ua, $touch, $type, $brand, $os, $browser[0], (array) ($list['tv_clients'] ?? []));
    if ($this->isIpad($ua, $touch)) {
      $os = ['iPadOS', $browser[0] === 'Safari' ? $browser[1] : null, false];
    }
    if ($brand === null && in_array($os[0], ['iOS', 'iPadOS', 'macOS', 'tvOS', 'watchOS'], true)) {
      $brand = 'Apple';
    }
    if ($brand === null) {
      foreach ((array) ($list['vendors'] ?? []) as [$vendor, $patterns]) {
        foreach ((array) $patterns as $p) {
          if ($this->match((string) $p . '[^a-z0-9]+', $ua) !== null) {
            $brand = (string) $vendor;
            break 2;
          }
        }
      }
    }

    $r = ['type' => $type, 'brand' => $brand, 'model' => $model, 'browser' => $browser[0], 'browser_version' => $browser[1], 'engine' => $browser[2],
          'os' => $os[0], 'os_version' => $os[1], 'list' => (string) $list['version']];
    return $r;
  }

  private function rules(string $ua, int $touch, ?string $type, ?string $brand, array $os, string $browser, array $tvClients): string {
    if (preg_match('/' . self::BOT_WORDS . '/i', $ua) && ($brand === null || preg_match('/compatible|https?:\/\//i', $ua))) {
      return 'Bot';
    }
    if ($this->isIpad($ua, $touch)) {
      return 'Tablet';
    }
    if ($type === null && $this->rule(self::VR_FRAGMENT, $ua) !== null) {
      $type = 'Wearable';
    }
    $android = $os[0] === 'Android' || stripos($ua, 'android') !== false;
    if ($type === null && $android && $this->rule('Chrome/[.0-9]*', $ua) !== null) {
      $type = $this->rule('(?:Mobile|eliboM)', $ua) !== null ? 'Mobile' : 'Tablet';
    }
    if ($type === 'Mobile' && $this->rule('Pad/APad', $ua) !== null) {
      $type = 'Tablet';
    }
    if ($type === null && $this->rule(self::TABLET_FRAGMENT, $ua) !== null) {
      $type = 'Tablet';
    }
    if ($type === null && $this->rule(self::MOBILE_FRAGMENT, $ua) !== null) {
      $type = 'Mobile';
    }
    if ($os[0] === 'KaiOS') {
      $type = 'Mobile';
    }
    if ($type === null && $this->rule('Touch', $ua) !== null
      && ($os[0] === 'Windows RT' || ($os[0] === 'Windows' && $os[1] !== null && version_compare($os[1], '8', '>=')))) {
      $type = 'Tablet';
    }
    if ($this->rule('Opera TV Store| OMI/', $ua) !== null || in_array($os[0], ['Coolita OS', 'VIDAA'], true)
      || (!in_array($type, ['TV', 'Wearable', 'Peripheral'], true) && $this->rule(self::TV_FRAGMENT, $ua) !== null)
      || ($type === null && $this->rule('SmartTV|Tizen.+ TV .+$|\(TV;', $ua) !== null)
      || in_array($browser, $tvClients, true)) {
      $type = 'TV';
    }
    if ($type !== 'Desktop' && $this->rule(self::DESKTOP_FRAGMENT, $ua) !== null) {
      $type = 'Desktop';
    }
    if ($type === null && $os[2]) {
      $type = 'Desktop';
    }
    return $type ?? $this->type($ua, $touch);
  }

  public function listVersion(): ?string {
    $list = $this->list();
    return $list ? (string) $list['version'] : null;
  }

  public function forget(): void {
    $this->list = null;
    $this->memo = [];
    $this->blocks = [];
  }

  public function compiles(string $re): bool {
    return @preg_match($this->wrap(self::PREFIX, $re), '') !== false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid pattern from the downloaded list must not print a warning: it is counted and the list rejected.
  }

  private function match(string $re, string $ua): ?array {
    $m = [];
    return @preg_match($this->wrap(self::PREFIX, $re), $ua, $m) === 1 ? $m : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the list is validated on download; a pattern PCRE still rejects is skipped, never a warning per visit.
  }

  private function rule(string $re, string $ua): ?array {
    $m = [];
    return preg_match($this->wrap(self::RULE_PREFIX, $re), $ua, $m) === 1 ? $m : null;
  }

  private function wrap(string $prefix, string $re): string {
    return '/' . $prefix . '(?:' . str_replace('/', '\/', $re) . ')/i';
  }

  private function modelName(string $tpl, array $m): ?string {
    if ($tpl === '') {
      return null;
    }
    $v = preg_replace_callback('/\$(\d)/', static fn (array $g) => (string) ($m[(int) $g[1]] ?? ''), $tpl);
    $v = trim((string) preg_replace('/ TD$/i', '', str_replace('_', ' ', (string) $v)));
    return $v === '' || $v === 'Build' ? null : substr($v, 0, 64);
  }

  private function first(string $key, array $rows, string $ua): ?array {
    if (!isset($this->blocks[$key])) {
      $this->blocks[$key] = [];
      foreach (array_chunk($rows, self::BLOCK, true) as $chunk) {
        $re = $this->wrap(self::PREFIX, implode('|', array_map(static fn ($r) => '(?:' . $r[0] . ')', $chunk)));
        $this->blocks[$key][] = [@preg_match($re, '') === false ? null : $re, array_keys($chunk)]; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a block that PCRE rejects is tested pattern by pattern, never a warning per visit.
      }
    }
    foreach ($this->blocks[$key] as [$re, $keys]) {
      if ($re !== null && preg_match($re, $ua) !== 1) {
        continue;
      }
      foreach ($keys as $k) {
        if (($m = $this->match((string) $rows[$k][0], $ua)) !== null) {
          return [$rows[$k], $m, $k];
        }
      }
    }
    return null;
  }

  private function version(string $tpl, array $m): ?string {
    if ($tpl === '') {
      return null;
    }
    $v = preg_replace_callback('/\$(\d)/', static fn (array $g) => (string) ($m[(int) $g[1]] ?? ''), $tpl);
    $v = trim(str_replace('_', '.', (string) $v), " .");
    return $v === '' ? null : substr($v, 0, 20);
  }

  private function list(): array|false {
    if ($this->list === null) {
      $handler    = $this->og->load('handler', 'analytics:device-list');
      $data       = $this->og->file->disk('storage')->json($handler::FILE, null);
      $this->list = is_array($data) && (int) ($data['v'] ?? 0) === $handler::FORMAT && !empty($data['version']) ? $data : false;
    }
    return $this->list;
  }

  public function isIpad(string $ua, int $touch): bool {
    return $touch > 1 && stripos($ua, 'Macintosh') !== false;
  }

  public function type(string $ua, int $touch = 0): string {
    if ($ua === '') {
      return 'Unknown';
    }
    if (preg_match('/' . self::BOT_WORDS . '/i', $ua)) {
      return 'Bot';
    }
    if ($this->isIpad($ua, $touch)) {
      return 'Tablet';
    }
    foreach (['ipad', 'tablet', 'kindle'] as $p) {
      if (stripos($ua, $p) !== false) {
        return 'Tablet';
      }
    }
    if (stripos($ua, 'android') !== false && stripos($ua, 'mobile') === false) {
      return 'Tablet';
    }
    foreach (['mobile', 'android', 'iphone', 'ipod', 'blackberry', 'opera mini'] as $p) {
      if (stripos($ua, $p) !== false) {
        return 'Mobile';
      }
    }
    return 'Desktop';
  }

  public function browser(string $ua): string {
    return match (true) {
      (bool) preg_match('/MSIE|Trident/i', $ua)  => 'Internet Explorer',
      (bool) preg_match('/Edg(e|A|iOS)?\//i', $ua) => 'Edge',
      (bool) preg_match('/OPR\/|Opera/i', $ua)    => 'Opera',
      (bool) preg_match('/SamsungBrowser/i', $ua) => 'Samsung Internet',
      (bool) preg_match('/Firefox|FxiOS/i', $ua)  => 'Firefox',
      (bool) preg_match('/Chrome|CriOS/i', $ua)   => 'Chrome',
      (bool) preg_match('/Safari/i', $ua)         => 'Safari',
      default                                     => 'Unknown',
    };
  }

  public function os(string $ua, int $touch = 0): string {
    return match (true) {
      $this->isIpad($ua, $touch)                         => 'iOS',
      (bool) preg_match('/Windows/i', $ua)               => 'Windows',
      (bool) preg_match('/iPhone|iPad|iPod|iOS/i', $ua)  => 'iOS',
      (bool) preg_match('/Android/i', $ua)               => 'Android',
      (bool) preg_match('/Mac OS X|Macintosh/i', $ua)    => 'macOS',
      (bool) preg_match('/CrOS/i', $ua)                  => 'ChromeOS',
      (bool) preg_match('/Linux/i', $ua)                 => 'Linux',
      default                                            => 'Unknown',
    };
  }
}

