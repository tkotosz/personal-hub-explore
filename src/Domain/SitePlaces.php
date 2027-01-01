<?php

declare(strict_types=1);

namespace App\Domain;

/** All that the owner's site is told of where they were. Everyone can read it, so each field is one named on purpose. */
final readonly class SitePlaces
{
    /**
     * Each by name: the order says nothing of when the owner was there.
     *
     * @param list<SiteArea> $countries
     * @param list<SiteArea> $regions
     * @param list<SiteArea> $towns
     * @param list<SiteSummit> $summits
     */
    public function __construct(
        public array $countries,
        public array $regions,
        public array $towns,
        public array $summits,
    ) {
    }
}
