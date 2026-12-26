<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\EncodedLine;
use App\Domain\Outline;
use App\Domain\SimplerLine;

/** A region's border with only the corners a map of its country needs. */
final readonly class DrawnShape
{
    private const float METERS = 200.0;

    /** @return list<string> its rings as encoded lines; a ring too small to see is left out, unless it is the only one */
    public static function of(Outline $outline): array
    {
        $rings = [];
        foreach ($outline->encoded() as $ring) {
            $line = EncodedLine::read($ring);
            $line[] = $line[0];
            // a ring made simpler in one go keeps its start only, so it goes in two halves
            $half = intdiv(count($line), 2);
            $simpler = [
                ...SimplerLine::of(array_slice($line, 0, $half + 1), self::METERS),
                ...array_slice(SimplerLine::of(array_slice($line, $half), self::METERS), 1, -1),
            ];
            if (count($simpler) > 2) {
                $rings[] = EncodedLine::of($simpler);
            }
        }

        return $rings === [] ? $outline->encoded() : $rings;
    }
}
