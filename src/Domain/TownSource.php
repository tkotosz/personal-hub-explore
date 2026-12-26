<?php

declare(strict_types=1);

namespace App\Domain;

/** The map the towns come from (OpenStreetMap). */
interface TownSource
{
    /**
     * Read as they are used: a country can have thirty thousand.
     *
     * @return iterable<TownOnMap> at least one
     * @throws SourceUnavailable also in the middle: what came before it is not all
     */
    public function townsOf(CountryCode $country): iterable;
}
