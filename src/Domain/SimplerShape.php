<?php

declare(strict_types=1);

namespace App\Domain;

/** The outlines of a place with only the corners a small map needs, short to send: 4 decimals, about 11 meters. */
final class SimplerShape
{
    private const int DECIMALS = 4;

    private function __construct()
    {
    }

    /**
     * An outline that gets narrower than the tolerance is left out. The largest one always stays, with finer corners
     * when it is that small, so that every place is there.
     *
     * @param list<string> $rings as `Outline::encoded()` gives them
     * @return list<string>
     */
    public static function of(array $rings, float $toleranceMeters): array
    {
        $lines = array_map(EncodedLine::read(...), $rings);
        $areas = array_map(self::area(...), $lines);
        $largest = $areas === [] ? null : array_search(max($areas), $areas, true);
        $shape = [];
        foreach ($lines as $i => $line) {
            $simpler = SimplerLine::ofRing($line, $toleranceMeters);
            if ($i === $largest) {
                for ($meters = $toleranceMeters / 2; count($simpler) < 3 && $meters > 1.0; $meters /= 2) {
                    $simpler = SimplerLine::ofRing($line, $meters);
                }
                $simpler = count($simpler) < 3 ? $line : $simpler;
            }
            if (count($simpler) > 2 || $i === $largest) {
                $shape[] = EncodedLine::of($simpler, self::DECIMALS);
            }
        }

        return $shape;
    }

    /**
     * To compare the outlines of one place with each other.
     *
     * @param list<array{float, float}> $ring
     */
    private static function area(array $ring): float
    {
        $twice = 0.0;
        $last = array_last($ring) ?? [0.0, 0.0];
        foreach ($ring as $corner) {
            $twice += $last[1] * $corner[0] - $corner[1] * $last[0];
            $last = $corner;
        }

        return abs($twice) * cos(deg2rad($last[0]));
    }
}
