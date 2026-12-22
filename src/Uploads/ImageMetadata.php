<?php

namespace Mediator\Uploads;

class ImageMetadata
{
    public static function stripped(string $bytes, string $type): ?string
    {
        return match ($type) {
            'image/jpeg' => self::fromJpeg($bytes),
            'image/png' => self::fromPng($bytes),
            'image/webp' => self::fromWebp($bytes),
            default => $bytes,
        };
    }

    private static function fromJpeg(string $bytes): ?string
    {
        $length = strlen($bytes);

        if (substr($bytes, 0, 2) !== "\xFF\xD8") {
            return null;
        }

        $kept = "\xFF\xD8";
        $at = 2;

        while ($at + 2 <= $length) {
            if ($bytes[$at] !== "\xFF") {
                return null;
            }

            $marker = ord($bytes[$at + 1]);

            if ($marker === 0xFF) {
                $at++;

                continue;
            }

            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD8)) {
                $kept .= substr($bytes, $at, 2);
                $at += 2;

                continue;
            }

            if ($marker === 0xD9) {
                return $kept."\xFF\xD9";
            }

            if ($at + 4 > $length) {
                return null;
            }

            $size = unpack('n', substr($bytes, $at + 2, 2))[1] + 2;

            if ($size < 4 || $at + $size > $length) {
                return null;
            }

            if ($marker === 0xDA) {
                $start = $at;
                $at += $size;

                while ($at + 1 < $length) {
                    if ($bytes[$at] !== "\xFF") {
                        $at++;

                        continue;
                    }

                    $next = ord($bytes[$at + 1]);

                    if ($next === 0x00 || ($next >= 0xD0 && $next <= 0xD7)) {
                        $at += 2;
                    } elseif ($next === 0xFF) {
                        $at++;
                    } else {
                        break;
                    }
                }

                $kept .= substr($bytes, $start, $at - $start);

                continue;
            }

            $isMultiPicture = $marker === 0xE2 && substr($bytes, $at + 4, 4) === "MPF\x00";

            if (! in_array($marker, [0xE1, 0xED, 0xFE], true) && ! $isMultiPicture) {
                $kept .= substr($bytes, $at, $size);
            }

            $at += $size;
        }

        return null;
    }

    private static function fromPng(string $bytes): ?string
    {
        $length = strlen($bytes);

        if (substr($bytes, 0, 8) !== "\x89PNG\r\n\x1A\n") {
            return null;
        }

        $kept = substr($bytes, 0, 8);
        $at = 8;

        while ($at + 12 <= $length) {
            $size = unpack('N', substr($bytes, $at, 4))[1] + 12;

            if ($at + $size > $length) {
                return null;
            }

            $type = substr($bytes, $at + 4, 4);

            if (! in_array($type, ['eXIf', 'tEXt', 'iTXt', 'zTXt', 'tIME'], true)) {
                $kept .= substr($bytes, $at, $size);
            }

            $at += $size;

            if ($type === 'IEND') {
                return $kept;
            }
        }

        return null;
    }

    /**
     * @return list<int>|null
     */
    public static function gifFrameAreas(string $bytes): ?array
    {
        $length = strlen($bytes);

        if ($length < 13 || ! in_array(substr($bytes, 0, 6), ['GIF87a', 'GIF89a'], true)) {
            return null;
        }

        $at = 13 + self::gifPaletteBytes($bytes[10]);
        $areas = [];

        while ($at < $length) {
            $block = $bytes[$at];

            if ($block === "\x3B") {
                return $areas === [] ? null : $areas;
            }

            if ($block === "\x00") {
                $at++;

                continue;
            }

            if ($block === "\x21") {
                $at += 2;
            } elseif ($block === "\x2C" && $at + 10 < $length) {
                $areas[] = unpack('v', $bytes, $at + 5)[1] * unpack('v', $bytes, $at + 7)[1];
                $at += 11 + self::gifPaletteBytes($bytes[$at + 9]);
            } else {
                return null;
            }

            while ($at < $length && $bytes[$at] !== "\x00") {
                $at += ord($bytes[$at]) + 1;
            }

            if ($at >= $length) {
                return null;
            }

            $at++;
        }

        return $areas === [] || $at !== $length ? null : $areas;
    }

    private static function gifPaletteBytes(string $flags): int
    {
        return (ord($flags) & 0x80) === 0 ? 0 : 3 * 2 ** ((ord($flags) & 0x07) + 1);
    }

    private static function fromWebp(string $bytes): ?string
    {
        $length = strlen($bytes);

        if ($length < 12 || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP') {
            return null;
        }

        $body = '';
        $at = 12;

        while ($at + 8 <= $length) {
            $type = substr($bytes, $at, 4);
            $size = unpack('V', substr($bytes, $at + 4, 4))[1];
            $whole = 8 + $size + ($size % 2);

            if ($at + $whole > $length) {
                return null;
            }

            $chunk = substr($bytes, $at, $whole);

            if ($type === 'VP8X') {
                $chunk[8] = chr(ord($chunk[8]) & ~0x0C);
            }

            if (! in_array($type, ['EXIF', 'XMP '], true)) {
                $body .= $chunk;
            }

            $at += $whole;
        }

        return $at === $length ? 'RIFF'.pack('V', strlen($body) + 4).'WEBP'.$body : null;
    }
}
