<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Country;
use App\Domain\Presence;

/** A country and how much the owner was there. */
final readonly class CountryNumbers
{
    public function __construct(
        public Country $country,
        public Presence $presence,
        /** Null until its regions were read. */
        public ?int $regions,
        public int $visitedRegions,
        /** Null while they are not read. */
        public ?int $towns = null,
        public int $visitedTowns = 0,
    ) {
    }
}
