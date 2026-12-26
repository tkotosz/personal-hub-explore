<?php

declare(strict_types=1);

namespace App\Infrastructure\OpenStreetMap;

use App\Domain\Country;
use App\Domain\CountryCode;
use App\Domain\Outline;
use App\Domain\Region;
use App\Domain\RegionBorder;
use App\Domain\RegionId;
use App\Domain\RegionSource;
use App\Domain\SourceUnavailable;

/** OpenStreetMap's regions, a country at a time; which borders are its regions is in RegionLevels. */
final readonly class OverpassRegions implements RegionSource
{
    public function __construct(private Overpass $map)
    {
    }

    public function regionsOf(CountryCode $country): array
    {
        $wanted = RegionLevels::wanted($country);
        if ($wanted === null) {
            return [];
        }
        $regions = [];
        foreach ($this->map->borders($wanted) as $border) {
            $outline = $border->lines->outline();
            if ($outline === null) {
                throw new SourceUnavailable("The border of $border->name is not closed on OpenStreetMap.");
            }
            // the map may name one twice, at two levels
            $regions[$border->code ?? $border->id] ??= new RegionBorder(
                new Region(RegionId::fromTrusted($border->id), $country, $border->name),
                $outline,
            );
        }

        return array_values($regions);
    }

    public function borderOf(Country $country): Outline
    {
        foreach ($this->map->borders(RegionLevels::whole($country->code)) as $border) {
            $outline = $border->lines->outline();
            if ($outline !== null) {
                return $outline;
            }
        }

        throw new SourceUnavailable("OpenStreetMap has no closed border of $country->name.");
    }
}
