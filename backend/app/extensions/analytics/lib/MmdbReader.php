<?php
namespace OnlygrowAnalytics\App\Analytics\Lib;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fread -- random-access binary reads of the .mmdb; WP_Filesystem has no seek.

final class MmdbReader {

    private $fh;
    private $meta;
    private $nodeCount;
    private $recordSize;
    private $nodeSize;
    private $searchTreeSize;
    private $dataStart;

    public function __construct($file) {
        if (!file_exists($file)) throw new \RuntimeException("MMDB file not found: {$file}"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught by GeoHandler and written to the log, never output.
        $this->fh = fopen($file, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- random-access binary reads of the .mmdb; WP_Filesystem has no seek.
        if (!$this->fh) throw new \RuntimeException("Cannot open MMDB file: {$file}"); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught by GeoHandler and written to the log, never output.
        $this->readMetadata();
    }

    public function __destruct() {
        if ($this->fh) fclose($this->fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- pairs the fopen above.
    }

    public function lookup($ip) {
        $packed = @inet_pton($ip);
        if ($packed === false) return null;

        $isIPv4 = strlen($packed) === 4;
        if ($this->meta['ip_version'] === 6 && $isIPv4) {
            $packed = str_repeat("\x00", 12) . $packed;
        }

        $bitCount = strlen($packed) * 8;
        $node = 0;

        for ($i = 0; $i < $bitCount; $i++) {
            if ($node >= $this->nodeCount) break;
            $bit  = (ord($packed[(int)($i / 8)]) >> (7 - ($i % 8))) & 1;
            $node = $this->readNode($node, $bit);
            if ($node === $this->nodeCount) return null;
        }

        if ($node <= $this->nodeCount) return null;

        $offset = $node - $this->nodeCount - 16;
        return $this->readData($this->dataStart + $offset);
    }

    public function metadata() { return $this->meta; }

    private function readNode($nodeNum, $bit) {
        $offset = $nodeNum * $this->nodeSize;
        fseek($this->fh, $offset);
        $bytes = fread($this->fh, $this->nodeSize);

        switch ($this->recordSize) {
            case 24:
                return $bit === 0
                    ? unpack('N', "\x00" . substr($bytes, 0, 3))[1]
                    : unpack('N', "\x00" . substr($bytes, 3, 3))[1];
            case 28:
                $middle = ord($bytes[3]);
                return $bit === 0
                    ? (($middle & 0xF0) << 20) | unpack('N', "\x00" . substr($bytes, 0, 3))[1]
                    : (($middle & 0x0F) << 24) | unpack('N', "\x00" . substr($bytes, 4, 3))[1];
            case 32:
                return $bit === 0
                    ? unpack('N', substr($bytes, 0, 4))[1]
                    : unpack('N', substr($bytes, 4, 4))[1];
        }
        return 0;
    }

    private function readData($offset) {
        fseek($this->fh, $offset);
        $ctrlByte = ord(fread($this->fh, 1));
        $type     = $ctrlByte >> 5;
        if ($type === 0) $type = ord(fread($this->fh, 1)) + 7;
        $size = $ctrlByte & 0x1F;
        if ($size >= 29) {
            switch ($size) {
                case 29: $size = 29 + ord(fread($this->fh, 1)); break;
                case 30: $size = 285 + unpack('n', fread($this->fh, 2))[1]; break;
                case 31: $size = 65821 + unpack('N', "\x00" . fread($this->fh, 3))[1]; break;
            }
        }
        return $this->decodeByType($type, $size);
    }

    private function decodeByType($type, $size) {
        switch ($type) {
            case 1:  return $this->readPointer($size);
            case 2:  return $size > 0 ? fread($this->fh, $size) : '';
            case 3:  return unpack('E', fread($this->fh, 8))[1];
            case 4:  return $size > 0 ? fread($this->fh, $size) : '';
            case 5:  if (!$size) return 0; return unpack('n', str_pad(fread($this->fh, $size), 2, "\x00", STR_PAD_LEFT))[1];
            case 6:  if (!$size) return 0; return unpack('N', str_pad(fread($this->fh, $size), 4, "\x00", STR_PAD_LEFT))[1];
            case 7:  return $this->readMap($size);
            case 8:  return unpack('N', fread($this->fh, 4))[1];
            case 9:  if (!$size) return 0; return ltrim(bin2hex(fread($this->fh, $size)), '0') ?: '0';
            case 10: if (!$size) return '0'; return ltrim(bin2hex(fread($this->fh, $size)), '0') ?: '0';
            case 11: return $this->readArray($size);
            case 14: return $size !== 0;
            case 15: return unpack('G', fread($this->fh, 4))[1];
            default: if ($size > 0) fread($this->fh, $size); return null;
        }
    }

    private function readPointer($size) {
        $ptrSize = (($size >> 3) & 0x3) + 1;
        $ptrBase = $size & 0x07;
        $bytes   = fread($this->fh, $ptrSize);
        $savedPos = ftell($this->fh);

        switch ($ptrSize) {
            case 1: $ptr = ($ptrBase << 8)  | ord($bytes[0]); break;
            case 2: $ptr = ($ptrBase << 16) | unpack('n', $bytes)[1]; $ptr += 2048; break;
            case 3: $ptr = ($ptrBase << 24) | unpack('N', "\x00" . $bytes)[1]; $ptr += 526336; break;
            case 4: $ptr = unpack('N', $bytes)[1]; break;
            default: $ptr = 0;
        }

        $result = $this->readData($this->dataStart + $ptr);
        fseek($this->fh, $savedPos);
        return $result;
    }

    private function readMap($count) {
        $map = [];
        for ($i = 0; $i < $count; $i++) {
            $key       = $this->readData(ftell($this->fh));
            $map[$key] = $this->readData(ftell($this->fh));
        }
        return $map;
    }

    private function readArray($count) {
        $arr = [];
        for ($i = 0; $i < $count; $i++) {
            $arr[] = $this->readData(ftell($this->fh));
        }
        return $arr;
    }

    private function readMetadata() {
        $marker    = "\xAB\xCD\xEFMaxMind.com";
        fseek($this->fh, 0, SEEK_END);
        $fileSize  = ftell($this->fh);
        $searchStart = max(0, $fileSize - 128 * 1024);
        fseek($this->fh, $searchStart);
        $chunk = fread($this->fh, $fileSize - $searchStart);

        $pos = strrpos($chunk, $marker);
        if ($pos === false) throw new \RuntimeException("Invalid MMDB file: metadata marker not found");

        $metaOffset       = $searchStart + $pos + strlen($marker);
        $this->meta       = $this->readData($metaOffset);
        $this->nodeCount  = $this->meta['node_count'];
        $this->recordSize = $this->meta['record_size'];
        $this->nodeSize   = $this->recordSize * 2 / 8;
        $this->searchTreeSize = $this->nodeCount * $this->nodeSize;
        $this->dataStart  = $this->searchTreeSize + 16;
    }
}

