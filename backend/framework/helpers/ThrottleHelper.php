<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class ThrottleHelper implements OgAware {
  use OgAwareTrait;

  public function hit(string $key, int $max, int $seconds): int {
    $max     = max(1, $max);
    $seconds = max(1, $seconds);
    $wait    = 0;
    $this->store()->update($this->id($key), function ($entry) use ($max, $seconds, &$wait) {
      $now = time();
      if (!is_array($entry) || (int) ($entry['reset'] ?? 0) <= $now) {
        $entry = ['n' => 0, 'reset' => $now + $seconds];
      }
      if ((int) $entry['n'] >= $max) {
        $wait = (int) $entry['reset'] - $now;
        return $entry;
      }
      $entry['n'] = (int) $entry['n'] + 1;
      return $entry;
    }, $seconds);
    return $wait;
  }

  public function remaining(string $key, int $max): int {
    $entry = $this->store()->get($this->id($key));
    if (!is_array($entry) || (int) ($entry['reset'] ?? 0) <= time()) {
      return $max;
    }
    return max(0, $max - (int) $entry['n']);
  }

  public function clear(string $key): void {
    $this->store()->forget($this->id($key));
  }

  public function cleanup(): int {
    return $this->store()->cleanup();
  }

  private function store() {
    return $this->og->cache->disk('throttle');
  }

  private function id(string $key): string {
    return 'throttle.' . sha1($key);
  }
}

