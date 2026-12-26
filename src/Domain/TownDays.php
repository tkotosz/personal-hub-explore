<?php

declare(strict_types=1);

namespace App\Domain;

/** What happened in a town in all: near its center, or elsewhere inside its border. */
final readonly class TownDays
{
    /** So many are not taken in passing: the center of a big town can be far from what there is to see. */
    private const int MANY_PHOTOS = 20;

    public function __construct(
        public Place $place,
        /** Near its center. */
        public bool $reached,
        public int $days,
        public int $activities,
        public int $photos,
        public Day $firstDay,
        public Day $lastDay,
    ) {
    }

    /** Whether it makes the town a visited one. If not, they only passed through. */
    public function isVisit(): bool
    {
        return $this->reached || $this->photos >= self::MANY_PHOTOS;
    }
}
