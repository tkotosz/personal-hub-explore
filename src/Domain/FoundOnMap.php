<?php

declare(strict_types=1);

namespace App\Domain;

/** A place the map knows. */
final readonly class FoundOnMap
{
    public function __construct(
        public MapId $id,
        public string $name,
        /** With the town, the region and the country it is in. */
        public string $fullName,
        /** What it is, in the map's own words. */
        public string $type,
        public Position $position,
        public ?CountryCode $country,
    ) {
    }
}
