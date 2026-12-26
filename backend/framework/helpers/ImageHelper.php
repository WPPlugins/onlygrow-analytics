<?php
namespace OnlyGrow\Helpers;

defined('ABSPATH') || exit;

use OgAware;
use OgAwareTrait;

final class ImageHelper implements OgAware {
  use OgAwareTrait;

  private const LOG = ['layer' => 'framework', 'module' => 'image'];

  private const SHRINK       = 0.8;
  private const QUALITY_STEP = 15;

  private const MAX_PASSES = 12;

  private const WRITERS = [
    'webp' => ['fn' => 'imagewebp', 'ext' => 'webp', 'mime' => 'image/webp', 'alpha' => true],
    'jpeg' => ['fn' => 'imagejpeg', 'ext' => 'jpg',  'mime' => 'image/jpeg', 'alpha' => false],
    'png'  => ['fn' => 'imagepng',  'ext' => 'png',  'mime' => 'image/png',  'alpha' => true],
  ];

  public function process(string $file, array $target): array {
    $from = $this->describe($file);
    $keep = ['changed' => false, 'path' => $file, 'passes' => 0, 'from' => $from]
          + ['mime' => $from['mime'], 'ext' => $from['ext'], 'width' => $from['width'],
             'height' => $from['height'], 'bytes' => $from['bytes']];

    if (!$this->supported($from['mime'])) {
      return ['skipped' => 'no_es_imagen_procesable'] + $keep;
    }
    if ($from['mime'] === 'image/gif') {
      return ['skipped' => 'gif_no_se_toca'] + $keep;
    }

    $format = $this->targetFormat($target['to'] ?? null, $from['mime']);
    if ($format === null) {
      $this->og->log->warning('El servidor no sabe escribir ese formato: se guarda el original', [
        'to' => $target['to'] ?? null, 'gd' => extension_loaded('gd'),
      ], self::LOG);
      return ['skipped' => 'formato_no_soportado'] + $keep;
    }

    $maxWidth = (int) ($target['max_width'] ?? 0);
    $targetKb = (int) ($target['target_kb'] ?? 0);
    $minWidth = (int) ($target['min_width'] ?? 0);
    [$quality, $minQuality] = $this->qualityRange($target['quality'] ?? null);

    $writer = self::WRITERS[$format];
    if ($from['mime'] === $writer['mime']
        && ($maxWidth <= 0 || $from['width'] <= $maxWidth)
        && ($targetKb <= 0 || $from['bytes'] <= $targetKb * 1024)) {
      return ['skipped' => 'ya_cumple'] + $keep;
    }

    $engine = $this->engineFor($format);
    $src    = $engine === 'imagick' ? $this->openImagick($file) : $this->openGd($file);

    if ($src === null) {
      $this->og->log->warning('No se pudo abrir la imagen: se guarda el original', [
        'mime' => $from['mime'], 'bytes' => $from['bytes'], 'engine' => $engine,
      ], self::LOG);
      return ['skipped' => 'ilegible'] + $keep;
    }

    [$origW, $origH] = $engine === 'imagick'
      ? [$src->getImageWidth(), $src->getImageHeight()]
      : [imagesx($src), imagesy($src)];
    $width = $maxWidth > 0 ? min($origW, $maxWidth) : $origW;
    $passes = 0;

    $out = rtrim(sys_get_temp_dir(), '/\\') . '/og-img-' . bin2hex(random_bytes(8))
         . '.' . self::WRITERS[$format]['ext'];

    do {
      $height = max(1, (int) round($origH * ($width / $origW)));
      $ok = $engine === 'imagick'
        ? $this->writeImagick($src, $width, $height, $quality, $format, $out)
        : $this->writeGd($src, $origW, $origH, $width, $height, $quality, $format, $out);

      if (!$ok) {
        $this->close($engine, $src);
        wp_delete_file($out);
        return ['skipped' => 'no_se_pudo_escribir'] + $keep;
      }
      $passes++;

      $bytes = $this->bytesOf($out);
      $done  = $targetKb <= 0 || $bytes <= $targetKb * 1024;

      $atFloor = $minWidth > 0 && $width <= $minWidth;
      if ($done || $passes >= self::MAX_PASSES || ($atFloor && $quality <= $minQuality)) {
        break;
      }

      if (!$atFloor) {
        $next  = (int) round($width * self::SHRINK);
        $width = $minWidth > 0 ? max($minWidth, $next) : $next;
      }
      $quality = max($minQuality, $quality - self::QUALITY_STEP);
    } while ($width >= 1);

    $this->close($engine, $src);

    $bytes = $this->bytesOf($out);

    if ($bytes >= $from['bytes']) {
      wp_delete_file($out);
      return ['skipped' => 'no_mejora'] + $keep;
    }

    [$w, $h] = [(int) @getimagesize($out)[0], (int) @getimagesize($out)[1]];

    $this->og->log->info('imagen procesada', [
      'de' => $from['width'] . 'x' . $from['height'] . ' ' . $this->kb($from['bytes']),
      'a'  => $w . 'x' . $h . ' ' . $this->kb($bytes) . ' ' . $format,
      'passes' => $passes, 'quality' => $quality,
    ], self::LOG);

    return [
      'changed' => true,  'path'  => $out,
      'mime'    => $writer['mime'], 'ext' => $writer['ext'],
      'width'   => $w, 'height' => $h, 'bytes' => $bytes,
      'passes'  => $passes, 'skipped' => null, 'from' => $from,
    ];
  }

  private function engineFor(string $format): ?string {
    if (class_exists('\Imagick')) {
      $soporta = (array) @\Imagick::queryFormats(strtoupper($format === 'jpeg' ? 'JPEG' : $format));
      if ($soporta !== []) {
        return 'imagick';
      }
    }
    return function_exists(self::WRITERS[$format]['fn']) ? 'gd' : null;
  }

  private function openImagick(string $file): ?object {
    try {
      $im = new \Imagick($file);
      $im = $im->coalesceImages();
      $im->autoOrient();
      return $im;
    } catch (\Throwable $e) {
      $this->og->log->warning('Imagick no pudo abrir la imagen', ['error' => $e->getMessage()], self::LOG);
      return null;
    }
  }

  private function openGd(string $file) {
    $src = @imagecreatefromstring((string) @file_get_contents($file));
    if (!$src) {
      return null;
    }
    $size = @getimagesize($file);
    return $this->applyExifRotation($src, $file, (string) ($size['mime'] ?? ''));
  }

  private function close(?string $engine, $src): void {
    if ($engine === 'imagick' && $src instanceof \Imagick) {
      $src->clear();
      return;
    }
    if ($src) {
      @imagedestroy($src);
    }
  }

  private function writeImagick(object $src, int $w, int $h, int $quality,
                                string $format, string $path): bool {
    try {
      $im = clone $src;
      $im->setImageFormat($format);
      $im->resizeImage($w, $h, \Imagick::FILTER_LANCZOS, 1);

      if (!self::WRITERS[$format]['alpha']) {
        $im->setImageBackgroundColor(new \ImagickPixel('white'));
        $im = $im->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
      }

      $im->setImageCompressionQuality($quality);
      $im->stripImage();

      $ok = $im->writeImage($path);
      $im->clear();

      return (bool) $ok && is_file($path) && $this->bytesOf($path) > 0;
    } catch (\Throwable $e) {
      $this->og->log->warning('Imagick falló al escribir', [
        'error' => $e->getMessage(), 'format' => $format,
      ], self::LOG);
      return false;
    }
  }

  private function writeGd($src, int $origW, int $origH, int $w, int $h, int $quality,
                          string $format, string $path): bool {
    $canvas = imagecreatetruecolor($w, $h);
    $writer = self::WRITERS[$format];

    if ($writer['alpha']) {
      imagealphablending($canvas, false);
      imagesavealpha($canvas, true);
      imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
    } else {
      imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
    }

    imagecopyresampled($canvas, $src, 0, 0, 0, 0, $w, $h, $origW, $origH);

    $ok = $format === 'png'
      ? @imagepng($canvas, $path, (int) round((100 - $quality) / 11.111))
      : @$writer['fn']($canvas, $path, $quality);

    imagedestroy($canvas);
    return (bool) $ok && is_file($path) && filesize($path) > 0;
  }

  private function applyExifRotation($src, string $file, string $mime) {
    if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
      return $src;
    }

    $exif = @exif_read_data($file);
    $rot  = match ((int) ($exif['Orientation'] ?? 0)) {
      3       => 180,
      6       => -90,
      8       => 90,
      default => 0,
    };
    if ($rot === 0) {
      return $src;
    }

    $rotated = @imagerotate($src, $rot, 0);
    if (!$rotated) {
      return $src;
    }
    imagedestroy($src);
    return $rotated;
  }

  private function describe(string $file): array {
    $size = @getimagesize($file);
    return [
      'mime'   => (string) ($size['mime'] ?? ''),
      'ext'    => strtolower((string) pathinfo($file, PATHINFO_EXTENSION)),
      'width'  => (int) ($size[0] ?? 0),
      'height' => (int) ($size[1] ?? 0),
      'bytes'  => $this->bytesOf($file),
    ];
  }

  private function bytesOf(string $file): int {
    clearstatcache(true, $file);
    return (int) @filesize($file);
  }

  private function supported(string $mime): bool {
    if (!extension_loaded('gd') && !class_exists('\Imagick')) {
      return false;
    }
    return in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
  }

  private function targetFormat(?string $to, string $fromMime): ?string {
    $wanted  = $to !== null ? strtolower(trim($to)) : null;
    $wanted  = $wanted === 'jpg' ? 'jpeg' : $wanted;
    $natural = match ($fromMime) {
      'image/png'  => 'png',
      'image/webp' => 'webp',
      default      => 'jpeg',
    };

    foreach ([$wanted, $natural] as $candidate) {
      if ($candidate !== null && isset(self::WRITERS[$candidate])
          && $this->engineFor($candidate) !== null) {
        return $candidate;
      }
    }
    return null;
  }

  private function qualityRange(mixed $quality): array {
    if (is_array($quality) && isset($quality[0])) {
      return [(int) $quality[0], (int) ($quality[1] ?? 40)];
    }
    if (is_numeric($quality)) {
      return [(int) $quality, (int) $quality];
    }
    return [95, 40];
  }

  private function kb(int $bytes): string {
    return round($bytes / 1024, 1) . ' KB';
  }
}

