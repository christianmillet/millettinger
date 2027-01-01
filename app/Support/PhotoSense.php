<?php

namespace App\Support;

use GdImage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What can be told about a photo without anyone looking at it: when it was
 * taken, how sharp it is, and whether it is nearly the same picture as the
 * one before (someone holding the button down).
 */
class PhotoSense
{
    /** The fingerprint is this many brightness steps square: 256 bits. */
    private const STEPS = 16;

    /** Sharpness is measured at one size, so photos can be compared. */
    private const EDGE = 320;

    /**
     * How many of the 256 bits may differ for two shots this many seconds
     * apart to be the same picture. Measured on a real party: shots from one
     * burst sit under 100, the next subject over 105.
     */
    private const SAME = [2 => 100, 6 => 90, 20 => 75];

    /** The same pose picked up again a minute later: likely repeats, but only someone looking can say. */
    private const MAYBE = [120 => 85];

    /** Past this many, a burst starts over, so one run never swallows an afternoon. */
    private const BURST = 12;

    /**
     * From the camera's own stamp, or a file name like 20261224-143000.mp4
     * (clips carry no stamp we can read).
     */
    public static function takenAt(string $path, ?string $name = null): ?Carbon
    {
        $name ??= basename($path);
        $stamp = function_exists('exif_read_data') && @exif_imagetype($path) === IMAGETYPE_JPEG
            ? ((@exif_read_data($path) ?: [])['DateTimeOriginal'] ?? null) : null;
        if (is_string($stamp) && ! str_starts_with($stamp, '0000')) {
            return rescue(fn () => Carbon::createFromFormat('Y:m:d H:i:s', $stamp), null, false);
        }

        return preg_match('/(20\d{6})[-_](\d{6})/', $name, $m)
            ? rescue(fn () => Carbon::createFromFormat('YmdHis', $m[1].$m[2]), null, false)
            : null;
    }

    /**
     * @param  string  $jpeg  The bytes of a small upright copy.
     * @return array{sharpness: float, fingerprint: string}|null
     */
    public static function measure(string $jpeg): ?array
    {
        $image = @imagecreatefromstring($jpeg);
        if (! $image) {
            return null;
        }

        return ['sharpness' => self::sharpness($image), 'fingerprint' => self::fingerprint($image)];
    }

    /** How many of the 256 bits two fingerprints differ in. */
    public static function distance(string $a, string $b): int
    {
        return substr_count(implode('', array_map(
            fn (int $x, int $y) => decbin($x ^ $y),
            array_values(unpack('C*', (string) hex2bin($a)) ?: []),
            array_values(unpack('C*', (string) hex2bin($b)) ?: []),
        )), '1');
    }

    /**
     * Splits photos into bursts: runs of nearly the same picture, seconds
     * apart. A photo unlike its neighbours is a burst of one.
     *
     * With $maybe, shots that only might be repeats stay together too, so they
     * can be compared side by side.
     *
     * @template T of object{taken_at: ?Carbon, fingerprint: ?string}
     *
     * @param  Collection<int, T>  $photos  In the order taken.
     * @return Collection<int, Collection<int, T>>
     */
    public static function bursts(Collection $photos, bool $maybe = false): Collection
    {
        $bursts = collect();
        $last = null;
        foreach ($photos as $photo) {
            if ($last && self::same($last, $photo, $maybe) && $bursts->last()->count() < self::BURST) {
                $bursts->last()->push($photo);
            } else {
                $bursts->push(collect([$photo]));
            }
            $last = $photo;
        }

        return $bursts;
    }

    private static function same(object $a, object $b, bool $maybe): bool
    {
        if (! $a->fingerprint || ! $b->fingerprint) {
            return false;
        }
        // With no clock to go by, only all but identical pictures count.
        $apart = $a->taken_at && $b->taken_at ? abs($a->taken_at->diffInSeconds($b->taken_at)) : 20;
        foreach (self::SAME + ($maybe ? self::MAYBE : []) as $seconds => $bits) {
            if ($apart <= $seconds) {
                return self::distance($a->fingerprint, $b->fingerprint) <= $bits;
            }
        }

        return false;
    }

    /** Whether each spot is brighter than the one to its right, across a tiny copy. */
    private static function fingerprint(GdImage $image): string
    {
        $tiny = imagecreatetruecolor(self::STEPS + 1, self::STEPS);
        imagecopyresampled($tiny, $image, 0, 0, 0, 0, self::STEPS + 1, self::STEPS, imagesx($image), imagesy($image));
        $bits = '';
        for ($y = 0; $y < self::STEPS; $y++) {
            for ($x = 0; $x < self::STEPS; $x++) {
                $bits .= self::light($tiny, $x, $y) > self::light($tiny, $x + 1, $y) ? '1' : '0';
            }
        }

        return implode('', array_map(fn (string $byte) => sprintf('%02x', bindec($byte)), str_split($bits, 8)));
    }

    /**
     * How much fine edge there is (the spread of the Laplacian) in the
     * sharpest part of the picture, so a sharp face in front of a soft
     * background still counts as sharp.
     */
    private static function sharpness(GdImage $image): float
    {
        $scale = self::EDGE / max(imagesx($image), imagesy($image));
        [$w, $h] = [max(8, (int) (imagesx($image) * $scale)), max(8, (int) (imagesy($image) * $scale))];
        $small = imagecreatetruecolor($w, $h);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $w, $h, imagesx($image), imagesy($image));

        $light = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $light[$y][$x] = self::light($small, $x, $y);
            }
        }

        $parts = [];
        for ($y = 1; $y < $h - 1; $y++) {
            for ($x = 1; $x < $w - 1; $x++) {
                $edge = 4 * $light[$y][$x] - $light[$y - 1][$x] - $light[$y + 1][$x] - $light[$y][$x - 1] - $light[$y][$x + 1];
                $part = intdiv($y * 4, $h) * 4 + intdiv($x * 4, $w);
                $parts[$part][0] = ($parts[$part][0] ?? 0) + 1;
                $parts[$part][1] = ($parts[$part][1] ?? 0) + $edge;
                $parts[$part][2] = ($parts[$part][2] ?? 0) + $edge * $edge;
            }
        }
        $spread = array_map(fn (array $p) => $p[2] / $p[0] - ($p[1] / $p[0]) ** 2, $parts);
        rsort($spread);

        return round(array_sum(array_slice($spread, 0, 4)) / max(1, min(4, count($spread))), 2);
    }

    private static function light(GdImage $image, int $x, int $y): float
    {
        $rgb = imagecolorat($image, $x, $y);

        return (($rgb >> 16) & 255) * .299 + (($rgb >> 8) & 255) * .587 + ($rgb & 255) * .114;
    }
}
