<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The points an activity recorded, put into lines. Two points one after the other that are far apart are a pause:
 * the owner may have gone any way between them, so no line joins them.
 */
final class Recording
{
    /** Points this far apart in both distance and time are a pause. */
    private const float METERS = 200.0;
    private const int SECONDS = 120;
    /** No line between two points is longer, however soon the next one came. */
    private const float LONGEST_METERS = 1000.0;
    /** Meters in one degree of latitude. */
    private const float METERS_PER_DEGREE = 111_195.0;

    private function __construct()
    {
    }

    /**
     * @param iterable<array{float, float, int}> $points latitudes and longitudes in degrees, and when, in seconds
     * @return list<list<array{float, float, int}>>
     */
    public static function lines(iterable $points): array
    {
        $lines = $line = [];
        $last = null;
        foreach ($points as $point) {
            if (abs($point[0]) > 90.0 || abs($point[1]) > 180.0) {
                continue;
            }
            if ($last !== null && self::isPauseBetween($last, $point)) {
                $lines[] = $line;
                $line = [];
            }
            $line[] = $last = $point;
        }

        return $line === [] ? $lines : [...$lines, $line];
    }

    /**
     * @param array{float, float, int} $from
     * @param array{float, float, int} $to
     */
    private static function isPauseBetween(array $from, array $to): bool
    {
        $north = ($to[0] - $from[0]) * self::METERS_PER_DEGREE;
        $east = ($to[1] - $from[1]) * self::METERS_PER_DEGREE * cos(deg2rad($from[0]));
        $meters = hypot($north, $east);

        return $meters > self::METERS
            && ($meters > self::LONGEST_METERS || $to[2] - $from[2] > self::SECONDS);
    }
}
