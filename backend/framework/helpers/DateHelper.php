<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class DateHelper implements OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework', 'module' => 'date'];

  public function userTimezone(): string {
    $tz = $this->og->request()->header('X-User-Timezone', 'UTC') ?: 'UTC';
    try {
      new \DateTimeZone($tz);
      return $tz;
    } catch (\Exception $e) {
      $this->og->log->warning('timezone de usuario inválida, usando UTC', ['tz' => $tz, 'error' => $e->getMessage()], self::LOG);
      return 'UTC';
    }
  }

  private function zone(string $timezone): \DateTimeZone {
    return $this->og->country->zone($timezone);
  }

  public function now(): Moment {
    return new Moment($this, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
  }

  public function at(string|int $when): Moment {
    if (is_int($when)) {
      return new Moment($this, (new \DateTimeImmutable('@' . $when))->setTimezone(new \DateTimeZone('UTC')));
    }
    try {
      return new Moment($this, new \DateTimeImmutable(trim($when), new \DateTimeZone('UTC')));
    } catch (\Exception) {
      throw new \InvalidArgumentException("Fecha no parseable: '{$when}'"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }
  }

  public function zoneFor(?string $timezone = null): \DateTimeZone {
    $tz = $timezone ?? $this->userTimezone();
    try {
      return $this->zone($tz);
    } catch (\Exception $e) {
      $this->og->log->warning('timezone inválida, usando UTC', ['tz' => $tz, 'error' => $e->getMessage()], self::LOG);
      return new \DateTimeZone('UTC');
    }
  }

  public function localDateToUtcRange(string $date, string $timezone = 'UTC'): array {
    try {
      $tz  = $this->zone($timezone);
      $utc = new \DateTimeZone('UTC');
      $offset = $tz->getOffset(new \DateTime('now', $utc));
      $start  = (new \DateTime($date . ' 00:00:00', $tz))->setTimezone($utc);
      $end    = (new \DateTime($date . ' 23:59:59', $tz))->setTimezone($utc);
      return [
        'start'        => $start->format('Y-m-d H:i:s'),
        'end'          => $end->format('Y-m-d H:i:s'),
        'offset_hours' => $offset / 3600,
        'offset_sec'   => $offset,
      ];
    } catch (\Exception $e) {
      $this->og->log->warning('timezone inválida en localDateToUtcRange, sin offset', ['tz' => $timezone, 'error' => $e->getMessage()], self::LOG);
      return [
        'start' => "{$date} 00:00:00", 'end' => "{$date} 23:59:59",
        'offset_hours' => 0.0, 'offset_sec' => 0,
      ];
    }
  }

  public function range(string $range, string $timezone = 'UTC'): ?array {
    try {
      $tz = $this->zone($timezone);
    } catch (\Exception $e) {
      $this->og->log->warning('timezone inválida en range, usando UTC', ['tz' => $timezone, 'error' => $e->getMessage()], self::LOG);
      $tz = new \DateTimeZone('UTC');
    }
    $utc   = new \DateTimeZone('UTC');
    $start = new \DateTime('now', $tz);
    $end   = clone $start;

    switch ($range) {
      case 'today':
        $start->setTime(0, 0, 0);           $end->setTime(23, 59, 59); break;
      case 'yesterday':
        $start->modify('-1 day')->setTime(0, 0, 0); $end->modify('-1 day')->setTime(23, 59, 59); break;
      case 'yesterday_today':
        $start->modify('-1 day')->setTime(0, 0, 0); $end->setTime(23, 59, 59); break;
      case 'last_3_days':  case 'last_7_days':  case 'last_10_days':
      case 'last_15_days': case 'last_30_days':
        $n = (int) explode('_', $range)[1];
        $start->modify("-{$n} days")->setTime(0, 0, 0); $end->modify('-1 day')->setTime(23, 59, 59); break;
      case 'this_week':
        $start->modify('monday this week')->setTime(0, 0, 0); $end->setTime(23, 59, 59); break;
      case 'this_month':
        $start->modify('first day of this month')->setTime(0, 0, 0);
        $end->modify('last day of this month')->setTime(23, 59, 59); break;
      case 'last_month':
        $start->modify('first day of last month')->setTime(0, 0, 0);
        $end->modify('last day of last month')->setTime(23, 59, 59); break;
      default:
        return null;
    }

    return [
      'start' => $start->setTimezone($utc)->format('Y-m-d H:i:s'),
      'end'   => $end->setTimezone($utc)->format('Y-m-d H:i:s'),
    ];
  }

  private function localDay(string $date, string $timezone): string {
    $utc = new \DateTimeZone('UTC');
    try {
      $tz = $this->zone($timezone);
    } catch (\Exception $e) {
      $this->og->log->warning('timezone inválida en localDay, usando UTC', ['tz' => $timezone, 'error' => $e->getMessage()], self::LOG);
      $tz = $utc;
    }
    return (new \DateTime($date, $utc))->setTimezone($tz)->format('Y-m-d');
  }

  public function today(?string $timezone = null): string {
    $tz = $timezone ?? $this->userTimezone();
    return $this->localDay('now', $tz);
  }

  public function diffDays(string $from, ?string $to = null): int {
    $to ??= $this->today();
    return (new \DateTime($from))->diff(new \DateTime($to))->days;
  }

  public function addDays(string $date, int $days): string {
    return (new \DateTime($date))->modify("+{$days} days")->format('Y-m-d');
  }

  public function subDays(string $date, int $days): string {
    return (new \DateTime($date))->modify("-{$days} days")->format('Y-m-d');
  }

  public function addMonths(string $date, int $months): string {
    $d = new \DateTimeImmutable($date);

    $year  = (int) $d->format('Y');
    $month = (int) $d->format('n');
    $day   = (int) $d->format('j');

    $total = ($year * 12) + ($month - 1) + $months;
    $year  = intdiv($total, 12);
    $month = ($total % 12) + 1;
    if ($month < 1) {
      $month += 12;
      $year--;
    }

    $first = $d->setDate($year, $month, 1);
    $day   = min($day, (int) $first->format('t'));

    $out = $first->setDate($year, $month, $day);

    return $this->hasTime($date) ? $out->format('Y-m-d H:i:s') : $out->format('Y-m-d');
  }

  public function subMonths(string $date, int $months): string {
    return $this->addMonths($date, -$months);
  }

  private function hasTime(string $date): bool {
    return (bool) preg_match('/\d{1,2}:\d{2}/', $date);
  }

  public function isToday(string $date, ?string $timezone = null): bool {
    $tz = $timezone ?? $this->userTimezone();
    return $this->localDay($date, $tz) === $this->localDay('now', $tz);
  }

  public function isYesterday(string $date, ?string $timezone = null): bool {
    $tz = $timezone ?? $this->userTimezone();
    return $this->localDay($date, $tz) === $this->localDay('yesterday', $tz);
  }

  public function timestamp(?string $date = null): int {
    if ($date === null) {
      return time();
    }
    $ts = strtotime($date);
    if ($ts === false) {
      throw new \InvalidArgumentException("Fecha no parseable: '{$date}'"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message for the log and for developers; the router only returns it inside JSON in debug mode, never as HTML.
    }
    return $ts;
  }

  public function toMysql(?string $date = null): string {
    return gmdate('Y-m-d H:i:s', $this->timestamp($date));
  }

  public function toMysqlDate(?string $date = null): string {
    return gmdate('Y-m-d', $this->timestamp($date));
  }

  public function inZone(?string $utc, string $timezone, string $format = 'Y-m-d H:i'): string {
    $raw = trim((string) $utc);
    if ($raw === '') {
      return '';
    }
    try {
      return (new \DateTimeImmutable($raw, new \DateTimeZone('UTC')))
        ->setTimezone(new \DateTimeZone($timezone))
        ->format($format);
    } catch (\Throwable) {
      return $raw;
    }
  }
}

final class Moment {

  public function __construct(
    private readonly DateHelper $date,
    private readonly \DateTimeImmutable $at,
  ) {}

  public function toMysql(): string { return $this->at->format('Y-m-d H:i:s'); }
  public function toDate(): string  { return $this->at->format('Y-m-d'); }
  public function timestamp(): int  { return $this->at->getTimestamp(); }
  public function format(string $format): string { return $this->at->format($format); }

  public function addMinutes(int $n): self { return $this->shift("{$n} minutes"); }
  public function addHours(int $n): self   { return $this->shift("{$n} hours"); }
  public function addDays(int $n): self    { return $this->shift("{$n} days"); }
  public function subMinutes(int $n): self { return $this->addMinutes(-$n); }
  public function subHours(int $n): self   { return $this->addHours(-$n); }
  public function subDays(int $n): self    { return $this->addDays(-$n); }

  public function addMonths(int $n): self {
    return new self($this->date, new \DateTimeImmutable($this->date->addMonths($this->toMysql(), $n), new \DateTimeZone('UTC')));
  }
  public function subMonths(int $n): self { return $this->addMonths(-$n); }

  public function isPast(): bool   { return $this->at < new \DateTimeImmutable('now', new \DateTimeZone('UTC')); }
  public function isFuture(): bool { return $this->at > new \DateTimeImmutable('now', new \DateTimeZone('UTC')); }
  public function isBefore(self $other): bool { return $this->at < $other->at; }
  public function isAfter(self $other): bool  { return $this->at > $other->at; }

  public function diffInMinutes(self $other): int { return intdiv($other->timestamp() - $this->timestamp(), 60); }
  public function diffInDays(self $other): int    { return intdiv($other->timestamp() - $this->timestamp(), 86400); }

  public function localDay(?string $tz = null): string { return $this->inZone($tz, 'Y-m-d'); }
  public function isToday(?string $tz = null): bool     { return $this->localDay($tz) === $this->date->now()->localDay($tz); }
  public function isYesterday(?string $tz = null): bool { return $this->localDay($tz) === $this->date->now()->subDays(1)->localDay($tz); }

  public function inZone(?string $tz = null, string $format = 'Y-m-d H:i'): string {
    return $this->at->setTimezone($this->date->zoneFor($tz))->format($format);
  }

  public function startOfDay(?string $tz = null): self {
    $zone = $this->date->zoneFor($tz);
    $local = $this->at->setTimezone($zone)->setTime(0, 0, 0);
    return new self($this->date, $local->setTimezone(new \DateTimeZone('UTC')));
  }
  public function endOfDay(?string $tz = null): self {
    $zone = $this->date->zoneFor($tz);
    $local = $this->at->setTimezone($zone)->setTime(23, 59, 59);
    return new self($this->date, $local->setTimezone(new \DateTimeZone('UTC')));
  }

  public function __toString(): string { return $this->toMysql(); }

  private function shift(string $modifier): self {
    return new self($this->date, $this->at->modify($modifier));
  }
}

