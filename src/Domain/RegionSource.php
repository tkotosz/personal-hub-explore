<?php

declare(strict_types=1);

namespace App\Domain;

/** The map the regions come from (OpenStreetMap). */
interface RegionSource
{
    /**
     * @return list<RegionBorder> none for a country that has no regions
     * @throws SourceUnavailable when the map does not give the whole list
     */
    public function regionsOf(CountryCode $country): array;

    /** @throws SourceUnavailable */
    public function borderOf(Country $country): Outline;
}
