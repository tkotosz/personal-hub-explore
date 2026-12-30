<?php

declare(strict_types=1);

namespace App\Application\SearchMap\Data;

use App\Application\ShownSpot;
use App\Domain\FoundOnMap;

final readonly class PlaceFound
{
    public function __construct(
        public FoundOnMap $place,
        /** The spot it is already; null when it is new. */
        public ?ShownSpot $savedAs,
    ) {
    }
}
