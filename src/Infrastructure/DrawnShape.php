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
            $simpler = SimplerLine::ofRing(EncodedLine::read($ring), self::METERS);
            if (count($simpler) > 2) {
                $rings[] = EncodedLine::of($simpler);
            }
        }

        return $rings === [] ? $outline->encoded() : $rings;
    }
}
