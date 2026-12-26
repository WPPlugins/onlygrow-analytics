<?php
namespace OnlygrowAnalytics\App\Analytics\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class FlagHelper implements OgAware {
  use OgAwareTrait;

  public const HUMAN = 0;
  public const SPAM  = 1;
  public const BOT   = 2;

  public function excluded(): bool {
    return (bool) $this->og->helper('analytics:settings')->get('exclude_flagged');
  }

  public function clean(string $alias = ''): string {
    return $this->excluded() ? ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'flag = 0' : '';
  }

  public function counts(array $line): bool {
    return !$this->excluded() || (int) ($line['flag'] ?? 0) === self::HUMAN;
  }
}

