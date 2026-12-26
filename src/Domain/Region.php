<?php

declare(strict_types=1);

namespace App\Domain;

/** A county, province, department or state: the part of a country that is explored. */
final readonly class Region
{
    public function __construct(
        public RegionId $id,
        public CountryCode $country,
        public string $name,
    ) {
    }

    /** A country without regions is one region, itself: what is said about the one is said about the other. */
    public function isWholeCountry(): bool
    {
        return $this->id->equals(RegionId::ofWhole($this->country));
    }
}
