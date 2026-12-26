<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

final class CountryHelper {

  private const MAIN = [
    'US' => 'America/New_York',
    'CA' => 'America/Toronto',
    'MX' => 'America/Mexico_City',
    'BR' => 'America/Sao_Paulo',
    'CL' => 'America/Santiago',
    'EC' => 'America/Guayaquil',
    'ES' => 'Europe/Madrid',
    'PT' => 'Europe/Lisbon',
    'AR' => 'America/Argentina/Buenos_Aires',
    'RU' => 'Europe/Moscow',
    'AU' => 'Australia/Sydney',
    'ID' => 'Asia/Jakarta',
    'CN' => 'Asia/Shanghai',
    'IN' => 'Asia/Kolkata',
    'KZ' => 'Asia/Almaty',
    'CD' => 'Africa/Kinshasa',
    'UA' => 'Europe/Kyiv',
  ];

  private const CALLING_CODES = [
    '1787' => 'PR', '1809' => 'DO', '1829' => 'DO', '1849' => 'DO', '1868' => 'TT', '1876' => 'JM', '1939' => 'PR',
    '351' => 'PT', '353' => 'IE', '354' => 'IS', '358' => 'FI', '359' => 'BG', '380' => 'UA', '381' => 'RS',
    '385' => 'HR', '420' => 'CZ', '501' => 'BZ', '502' => 'GT', '503' => 'SV', '504' => 'HN', '505' => 'NI',
    '506' => 'CR', '507' => 'PA', '509' => 'HT', '591' => 'BO', '592' => 'GY', '593' => 'EC', '595' => 'PY',
    '597' => 'SR', '598' => 'UY', '30' => 'GR', '31' => 'NL', '32' => 'BE', '33' => 'FR', '34' => 'ES',
    '36' => 'HU', '39' => 'IT', '40' => 'RO', '41' => 'CH', '43' => 'AT', '44' => 'GB', '45' => 'DK',
    '46' => 'SE', '47' => 'NO', '48' => 'PL', '49' => 'DE', '51' => 'PE', '52' => 'MX', '53' => 'CU',
    '54' => 'AR', '55' => 'BR', '56' => 'CL', '57' => 'CO', '58' => 'VE', '1' => 'US',
  ];

  private const TZ_FIXES = [
    'America/Mexico_City'     => ['tzdata' => '2022.6', 'offset' => -21600, 'why' => 'MX abolió el DST en oct-2022'],
    'America/Merida'          => ['tzdata' => '2022.6', 'offset' => -21600, 'why' => 'MX abolió el DST en oct-2022'],
    'America/Monterrey'       => ['tzdata' => '2022.6', 'offset' => -21600, 'why' => 'MX abolió el DST en oct-2022'],
    'America/Bahia_Banderas'  => ['tzdata' => '2022.6', 'offset' => -21600, 'why' => 'MX abolió el DST en oct-2022'],
    'America/Chihuahua'       => ['tzdata' => '2022.6', 'offset' => -21600, 'why' => 'MX pasó Chihuahua a UTC-6 fijo en 2022'],
    'America/Mazatlan'        => ['tzdata' => '2022.6', 'offset' => -25200, 'why' => 'MX abolió el DST en oct-2022'],
    'America/Asuncion'        => ['tzdata' => '2024.2', 'offset' => -10800, 'why' => 'PY abolió el DST en oct-2024'],
  ];

  private const CA_AREAS = ['1204', '1226', '1236', '1249', '1250', '1263', '1289', '1306', '1343', '1365', '1367', '1368', '1382', '1387', '1403', '1416', '1418', '1431', '1437', '1438', '1450', '1468', '1474', '1506', '1514', '1519', '1548', '1579', '1581', '1584', '1587', '1604', '1613', '1639', '1647', '1672', '1683', '1705', '1709', '1742', '1753', '1778', '1782', '1807', '1819', '1825', '1867', '1873', '1902', '1905', '1942'];

  private ?array $zonas = null;

  public function timezone(string $code): string {
    $cc = strtoupper(trim($code));
    if (strlen($cc) !== 2) {
      return 'UTC';
    }
    if (isset(self::MAIN[$cc])) {
      return self::MAIN[$cc];
    }
    $zonas = \DateTimeZone::listIdentifiers(\DateTimeZone::PER_COUNTRY, $cc);
    return $zonas[0] ?? 'UTC';
  }

  public function zone(string $timezone): \DateTimeZone {
    $fix = self::TZ_FIXES[$timezone] ?? null;
    if ($fix === null || !$this->tzdataOlderThan($fix['tzdata'])) {
      return new \DateTimeZone($timezone);
    }

    new \DateTimeZone($timezone);

    $signo = $fix['offset'] < 0 ? '-' : '+';
    $abs   = abs($fix['offset']);
    return new \DateTimeZone(sprintf('%s%02d:%02d', $signo, intdiv($abs, 3600), intdiv($abs % 3600, 60)));
  }

  public function tzFixes(): array {
    $active = [];
    foreach (self::TZ_FIXES as $tz => $fix) {
      if ($this->tzdataOlderThan($fix['tzdata'])) {
        $active[] = ['timezone' => $tz, 'offset' => $this->offsetLabel($fix['offset']), 'why' => $fix['why']];
      }
    }
    return ['tzdata' => timezone_version_get(), 'active' => $active];
  }

  public function now(string $code): \DateTimeImmutable {
    return new \DateTimeImmutable('now', $this->zone($this->timezone($code)));
  }

  public function offset(string $code): string {
    $segundos = $this->zone($this->timezone($code))->getOffset(new \DateTime('now', new \DateTimeZone('UTC')));
    $signo    = $segundos < 0 ? '-' : '+';
    $segundos = abs($segundos);
    $horas    = intdiv($segundos, 3600);
    $minutos  = intdiv($segundos % 3600, 60);
    return 'UTC' . $signo . $horas . ($minutos ? ':' . str_pad((string) $minutos, 2, '0', STR_PAD_LEFT) : '');
  }

  public function name(string $code, string $locale = 'es'): string {
    $cc = strtoupper(trim($code));
    if (!class_exists('\Locale')) {
      return $cc;
    }
    $nombre = \Locale::getDisplayRegion('-' . $cc, $locale);
    return ($nombre !== '' && $nombre !== $cc) ? $nombre : $cc;
  }

  public function currency(string $code): string {
    $cc = strtoupper(trim($code));
    if (strlen($cc) !== 2 || !class_exists('\NumberFormatter')) {
      return '';
    }
    $moneda = (new \NumberFormatter('es_' . $cc, \NumberFormatter::CURRENCY))
      ->getTextAttribute(\NumberFormatter::CURRENCY_CODE);
    return ($moneda && $moneda !== 'XXX') ? $moneda : '';
  }

  public function fromPhone(string $number): ?string {
    $digits = preg_replace('/\D+/', '', $number) ?? '';
    if ($digits === '') {
      return null;
    }

    for ($len = 4; $len >= 1; $len--) {
      $prefix = substr($digits, 0, $len);
      if (isset(self::CALLING_CODES[$prefix])) {
        return self::CALLING_CODES[$prefix];
      }
      if ($len === 4 && in_array($prefix, self::CA_AREAS, true)) {
        return 'CA';
      }
    }

    return null;
  }

  public function get(string $code, string $locale = 'es'): ?array {
    $cc = strtoupper(trim($code));
    if (!isset($this->zonas()[$cc])) {
      return null;
    }
    $tz = $this->timezone($cc);
    return [
      'code'     => $cc,
      'name'     => $this->name($cc, $locale),
      'timezone' => $tz,
      'offset'   => $this->offset($cc),
      'region'   => strtolower(explode('/', $tz)[0]),
    ];
  }

  public function all(string $locale = 'es', string $region = ''): array {
    $region = strtolower(trim($region));
    $out    = [];
    foreach (array_keys($this->zonas()) as $cc) {
      $pais = $this->get($cc, $locale);
      if ($pais && ($region === '' || $pais['region'] === $region)) {
        $out[] = $pais;
      }
    }
    $this->ordenar($out);
    return $out;
  }

  private function zonas(): array {
    if ($this->zonas !== null) {
      return $this->zonas;
    }
    $mapa = [];
    foreach (timezone_identifiers_list() as $tz) {
      $cc = (new \DateTimeZone($tz))->getLocation()['country_code'] ?? '';
      if ($cc !== '' && $cc !== '??' && !isset($mapa[$cc])) {
        $mapa[$cc] = $tz;
      }
    }
    return $this->zonas = $mapa;
  }

  private function tzdataOlderThan(string $version): bool {
    return version_compare(timezone_version_get(), $version, '<');
  }

  private function offsetLabel(int $segundos): string {
    $signo = $segundos < 0 ? '-' : '+';
    $abs   = abs($segundos);
    return sprintf('%s%02d:%02d', $signo, intdiv($abs, 3600), intdiv($abs % 3600, 60));
  }

  private function ordenar(array &$paises): void {
    if (class_exists('\Collator')) {
      $collator = new \Collator('es');
      usort($paises, static fn($a, $b) => $collator->compare($a['name'], $b['name']));
      return;
    }
    usort($paises, static fn($a, $b) => strcmp($a['name'], $b['name']));
  }
}

