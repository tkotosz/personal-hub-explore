<?php

declare(strict_types=1);

namespace App\Domain;

/** What happened in a town in all: the days it was reached, or those its border was only crossed. */
final readonly class TownDays
{
    public function __construct(
        public Place $place,
        public bool $reached,
        public int $days,
        public int $activities,
        public int $photos,
        public Day $firstDay,
        public Day $lastDay,
    ) {
    }
}
