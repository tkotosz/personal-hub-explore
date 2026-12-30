<?php

declare(strict_types=1);

namespace App\Application\MergeSpots\Data;

final readonly class SpotsToMerge
{
    public function __construct(
        public string $keep,
        /** The one that is gone afterwards. */
        public string $merge,
    ) {
    }
}
