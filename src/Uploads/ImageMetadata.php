<?php

namespace Mediator\Uploads;

class ImageMetadata
{
    public static function stripped(string $bytes, string $type): string
    {
        return match ($type) {
            'image/jpeg' => self::fromJpeg($bytes),
            'image/png' => self::fromPng($bytes),
            'image/webp' => self::fromWebp($bytes),
            default => $bytes,
        };
    }

    private static function fromJpeg(string $bytes): string
    {
        $length = strlen($bytes);

        if (substr($bytes, 0, 2) !== "\xFF\xD8") {
            return $bytes;
        }

        $kept = "\xFF\xD8";
        $at = 2;

        while ($at + 4 <= $length) {
            if ($bytes[$at] !== "\xFF") {
                return $bytes;
            }

            $marker = ord($bytes[$at + 1]);

            if ($marker === 0xDA) {
                return $kept.substr($bytes, $at);
            }

            $size = unpack('n', substr($bytes, $at + 2, 2))[1] + 2;

            if (! in_array($marker, [0xE1, 0xED, 0xFE], true)) {
                $kept .= substr($bytes, $at, $size);
            }

            $at += $size;
        }

        return $bytes;
    }

    private static function fromPng(string $bytes): string
    {
        $length = strlen($bytes);

        if (substr($bytes, 0, 8) !== "\x89PNG\r\n\x1A\n") {
            return $bytes;
        }

        $kept = substr($bytes, 0, 8);
        $at = 8;

        while ($at + 12 <= $length) {
            $size = unpack('N', substr($bytes, $at, 4))[1] + 12;

            if (! in_array(substr($bytes, $at + 4, 4), ['eXIf', 'tEXt', 'iTXt', 'zTXt', 'tIME'], true)) {
                $kept .= substr($bytes, $at, $size);
            }

            $at += $size;
        }

        return $at === $length ? $kept : $bytes;
    }

    private static function fromWebp(string $bytes): string
    {
        $length = strlen($bytes);

        if ($length < 12 || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP') {
            return $bytes;
        }

        $body = '';
        $at = 12;

        while ($at + 8 <= $length) {
            $type = substr($bytes, $at, 4);
            $size = unpack('V', substr($bytes, $at + 4, 4))[1];
            $whole = 8 + $size + ($size % 2);
            $chunk = substr($bytes, $at, $whole);

            if ($type === 'VP8X') {
                $chunk[8] = chr(ord($chunk[8]) & ~0x0C);
            }

            if (! in_array($type, ['EXIF', 'XMP '], true)) {
                $body .= $chunk;
            }

            $at += $whole;
        }

        return $at >= $length ? 'RIFF'.pack('V', strlen($body) + 4).'WEBP'.$body : $bytes;
    }
}
