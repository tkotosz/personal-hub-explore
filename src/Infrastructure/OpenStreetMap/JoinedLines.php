<?php

declare(strict_types=1);

namespace App\Infrastructure\OpenStreetMap;

/**
 * The pieces of a route in the map, joined in their order into as few lines as they make. Each piece is drawn in
 * whichever direction, so it is turned to go on from the one before. Where the ways there and back differ, the second
 * is a line of its own.
 */
final class JoinedLines
{
    private const float METERS_PER_DEGREE = 111_195.0;
    /** A gap this short is only a missing crossing: the line goes over it. */
    private const float GAP_METERS = 50.0;
    /** A line this much of the first one's length is no short piece. */
    private const float LONG_SHARE = 0.1;

    private function __construct()
    {
    }

    /**
     * @param list<list<array{float, float}>> $pieces latitudes and longitudes, in degrees
     * @return list<non-empty-list<array{float, float}>>
     */
    public static function of(array $pieces): array
    {
        $joined = [];
        foreach (self::chained($pieces) as $line) {
            $last = array_key_last($joined);
            if ($last === null) {
                $joined[] = $line;
                continue;
            }
            $end = self::end($joined[$last]);
            $line = self::meters($end, [self::end($line)]) < self::meters($end, [$line[0]])
                ? array_reverse($line)
                : $line;
            if (self::meters($end, [$line[0]]) <= self::GAP_METERS) {
                array_push($joined[$last], ...$line);
            } else {
                $joined[] = $line;
            }
        }

        return $joined;
    }

    /**
     * Those that share a point with the one before, as one line.
     *
     * @param list<list<array{float, float}>> $pieces
     * @return list<non-empty-list<array{float, float}>>
     */
    private static function chained(array $pieces): array
    {
        $lines = [];
        $line = [];
        $isFirst = true;
        foreach ($pieces as $piece) {
            if ($piece === []) {
                continue;
            }
            if ($line === []) {
                $line = $piece;
                continue;
            }
            $ends = [$piece[0], self::end($piece)];
            if ($isFirst && !in_array(self::end($line), $ends, true) && in_array($line[0], $ends, true)) {
                $line = array_reverse($line);
            }
            if (in_array(self::end($line), $ends, true)) {
                $isOnward = $piece[0] === self::end($line);
                array_push($line, ...array_slice($isOnward ? $piece : array_reverse($piece), 1));
                $isFirst = false;
            } else {
                $lines[] = $line;
                $line = $piece;
                $isFirst = true;
            }
        }

        return self::started($line === [] ? $lines : [...$lines, $line]);
    }

    /**
     * The first one turned to end where the route goes on. A short piece in between, such as the other side of a
     * crossing, does not say where that is.
     *
     * @param list<non-empty-list<array{float, float}>> $lines
     * @return list<non-empty-list<array{float, float}>>
     */
    private static function started(array $lines): array
    {
        $first = array_shift($lines);
        if ($first === null) {
            return [];
        }
        $enough = self::length($first) * self::LONG_SHARE;
        $next = array_find($lines, static fn (array $line): bool => self::length($line) >= $enough)
            ?? $lines[0]
            ?? null;
        $isTurned = $next !== null && self::meters($first[0], $next) < self::meters(self::end($first), $next);

        return [$isTurned ? array_reverse($first) : $first, ...$lines];
    }

    /** @param non-empty-list<array{float, float}> $line */
    private static function length(array $line): float
    {
        $meters = 0.0;
        foreach (array_slice($line, 1) as $i => $point) {
            $meters += self::meters($line[$i], [$point]);
        }

        return $meters;
    }

    /**
     * @param non-empty-list<array{float, float}> $line
     * @return array{float, float}
     */
    private static function end(array $line): array
    {
        return $line[count($line) - 1];
    }

    /**
     * To the nearer end of the line, on a flat map: enough to compare, and for some meters.
     *
     * @param array{float, float} $from
     * @param non-empty-list<array{float, float}> $line
     */
    private static function meters(array $from, array $line): float
    {
        $eastward = cos(deg2rad($from[0]));

        return self::METERS_PER_DEGREE * min(array_map(
            static fn (array $to): float => hypot($to[0] - $from[0], ($to[1] - $from[1]) * $eastward),
            [$line[0], self::end($line)],
        ));
    }
}
