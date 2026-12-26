<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Country;
use App\Domain\Presence;
use App\Domain\Region;

/** A region and how much the owner was there. */
final readonly class RegionNumbers
{
    public function __construct(
        public Region $region,
        public Country $country,
        public Presence $presence,
        /** Null while they are not read. */
        public ?int $towns = null,
        public int $visitedTowns = 0,
    ) {
    }
}
