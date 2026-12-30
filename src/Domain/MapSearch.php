<?php

declare(strict_types=1);

namespace App\Domain;

/** Looks a place up in the map by its name. */
interface MapSearch
{
    /**
     * @return list<FoundOnMap> the best match first
     * @throws SourceUnavailable
     */
    public function find(string $words, ?CountryCode $country): array;
}
