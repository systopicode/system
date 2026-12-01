<?php

declare(strict_types=1);

namespace Systopic\System\Media;

/**
 * How long a video plays, in seconds - null when it cannot be told.
 *
 * MP4, M4V and MOV are read in PHP: the movie header (`moov/mvhd`) holds the
 * time scale and the duration. That needs no binary, so it works on a shared
 * host too, and it reads a few hundred bytes, so a list of videos can ask for
 * every row. The header may sit behind the media data (no "fast start"): the
 * boxes are skipped by their sizes, never read.
 *
 * Other containers (WebM) ask ffprobe, if the host has it.
 *
 *   VideoDuration::of(Files::originalPath($row))   // 42.48
 *   VideoDuration::format(62.4)                    // '1:02.4'
 */
final class VideoDuration
{
    /** @var array<string, ?float> path|mtime => seconds, per request */
    private static array $known = [];

    public static function of(string $path): ?float
    {
        $native = \fs::toNative($path);
        if (!is_file($native)) {
            return null;
        }
        $key = $native . '|' . (int) @filemtime($native);
        if (array_key_exists($key, self::$known)) {
            return self::$known[$key];
        }
        $ext = strtolower(pathinfo($native, PATHINFO_EXTENSION));
        $seconds = in_array($ext, ['mp4', 'm4v', 'mov'], true) ? self::fromMovieHeader($native) : null;
        return self::$known[$key] = $seconds ?? self::fromFfprobe($native);
    }

    /** 42.48 → '42.5', 62.4 → '1:02.4', 3725 → '1:02:05'. */
    public static function format(float $seconds): string
    {
        $seconds = round($seconds, 1);
        $tenths = fmod($seconds, 1.0) >= 0.05 ? sprintf('.%d', (int) round(fmod($seconds, 1.0) * 10)) : '';
        $whole = (int) floor($seconds);
        if ($whole < 60) {
            return $whole . $tenths;
        }
        $h = intdiv($whole, 3600);
        $m = intdiv($whole % 3600, 60);
        $s = $whole % 60;
        return $h > 0
            ? sprintf('%d:%02d:%02d', $h, $m, $s)
            : sprintf('%d:%02d', $m, $s) . $tenths;
    }

    /** The ISO base media file: top-level boxes until `moov`, inside it `mvhd`. */
    private static function fromMovieHeader(string $path): ?float
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        try {
            $size = (int) filesize($path);
            $moov = self::findBox($handle, 0, $size, 'moov');
            if ($moov === null) {
                return null;
            }
            $mvhd = self::findBox($handle, $moov[0], $moov[1], 'mvhd');
            if ($mvhd === null) {
                return null;
            }
            fseek($handle, $mvhd[0]);
            $head = (string) fread($handle, 32);
            if (strlen($head) < 20) {
                return null;
            }
            $version = ord($head[0]);
            if ($version === 1) {
                // version, flags (4) · created (8) · modified (8) · scale (4) · duration (8)
                if (strlen($head) < 32) {
                    return null;
                }
                $scale = unpack('N', substr($head, 20, 4))[1];
                $duration = self::uint64(substr($head, 24, 8));
            } else {
                // version, flags (4) · created (4) · modified (4) · scale (4) · duration (4)
                $scale = unpack('N', substr($head, 12, 4))[1];
                $duration = unpack('N', substr($head, 16, 4))[1];
            }
            if ($scale < 1 || $duration <= 0 || $duration === 0xFFFFFFFF) {
                return null;
            }
            return $duration / $scale;
        } finally {
            fclose($handle);
        }
    }

    /**
     * The box of that type between $from and $to.
     *
     * @return array{0: int, 1: int}|null where its content starts and ends
     */
    private static function findBox($handle, int $from, int $to, string $type): ?array
    {
        $at = $from;
        while ($at + 8 <= $to) {
            fseek($handle, $at);
            $header = (string) fread($handle, 8);
            if (strlen($header) < 8) {
                return null;
            }
            $length = unpack('N', substr($header, 0, 4))[1];
            $name = substr($header, 4, 4);
            $headerLength = 8;
            if ($length === 1) {
                $length = self::uint64((string) fread($handle, 8));
                $headerLength = 16;
            } elseif ($length === 0) {
                $length = $to - $at;   // to the end
            }
            if ($length < $headerLength) {
                return null;           // broken: stop instead of looping
            }
            if ($name === $type) {
                return [$at + $headerLength, min($to, $at + $length)];
            }
            $at += $length;
        }
        return null;
    }

    private static function uint64(string $bytes): int
    {
        if (strlen($bytes) < 8) {
            return 0;
        }
        $parts = unpack('Nhigh/Nlow', $bytes);
        return ($parts['high'] << 32) | $parts['low'];
    }

    /** The container's duration as ffprobe reads it. */
    private static function fromFfprobe(string $path): ?float
    {
        $binary = \shellBinary::find('ffprobe');
        if ($binary === null || !function_exists('shell_exec')) {
            return null;
        }
        $output = @shell_exec(escapeshellarg($binary)
            . ' -v quiet -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 '
            . escapeshellarg($path));
        $value = is_string($output) ? trim($output) : '';
        return is_numeric($value) && (float) $value > 0 ? (float) $value : null;
    }
}
