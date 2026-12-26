<?php

declare(strict_types=1);

namespace App\Infrastructure\OpenStreetMap;

use App\Domain\Area;
use App\Domain\CountryCode;
use App\Domain\PlaceId;
use App\Domain\SourceUnavailable;
use App\Domain\TownOnMap;
use App\Domain\TownSource;
use Generator;

use function Safe\preg_replace;

/**
 * OpenStreetMap's towns with their official borders, a country at a time; which borders are its towns is in
 * TownLevels.
 *
 * Their centers: the point the map names in the border. Where it names none, the settlement inside with the town's
 * name, else the largest one.
 */
final readonly class OverpassTowns implements TownSource
{
    public function __construct(private Overpass $map)
    {
    }

    /** @return Generator<int, TownOnMap> */
    public function townsOf(CountryCode $country): Generator
    {
        $isEmpty = true;
        /** @var list<array{TownOnMap, Area, ?MapPlace}> $withoutCenter with the best place so far */
        $withoutCenter = [];
        foreach ($this->map->bordersAndPlaces(TownLevels::wanted($country), TownLevels::places()) as $found) {
            if ($found instanceof MapPlace) {
                // they come after the last border
                foreach ($withoutCenter as $i => [$town, $area, $best]) {
                    if (
                        $area->holds(...$found->position)
                        && $found->isBetterThan($best, $town->name)
                        && $town->outline->holds(...$found->position)
                    ) {
                        $withoutCenter[$i][2] = $found;
                    }
                }
                continue;
            }
            $town = self::town($found);
            if ($town === null) {
                continue;
            }
            $isEmpty = false;
            if ($town->center === null) {
                $withoutCenter[] = [$town, $town->outline->area(), null];
            } else {
                yield $town;
            }
        }
        foreach ($withoutCenter as [$town, , $place]) {
            yield new TownOnMap($town->id, $town->name, $place?->position, $town->outline);
        }
        if ($isEmpty) {
            throw new SourceUnavailable('OpenStreetMap gave no towns.');
        }
    }

    /** Null for one whose border is not closed: with thousands of them there is always one being drawn. */
    private static function town(MapBorder $found): ?TownOnMap
    {
        $outline = $found->lines->outline();

        return $outline === null ? null : new TownOnMap(
            PlaceId::fromTrusted($found->id),
            preg_replace(TownLevels::TITLE, '', $found->name),
            // one outside is a mistake on the map, or an office in the next town
            $found->center !== null && $outline->holds(...$found->center) ? $found->center : null,
            $outline,
        );
    }
}
