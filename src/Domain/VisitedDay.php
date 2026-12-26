<?php

declare(strict_types=1);

namespace App\Domain;

/** What happened on a day in one region, or in a country while its regions are not known. */
final readonly class VisitedDay
{
    /** @param list<string> $activities ids; one that went through two regions is in both */
    public function __construct(
        public CountryCode $country,
        public ?RegionId $region,
        public Day $day,
        public array $activities,
        public int $photos,
    ) {
    }
}
