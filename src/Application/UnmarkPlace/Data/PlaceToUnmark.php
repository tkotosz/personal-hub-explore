<?php

declare(strict_types=1);

namespace App\Application\UnmarkPlace\Data;

final readonly class PlaceToUnmark
{
    public function __construct(
        /** A country's code or a region's id. */
        public string $place,
    ) {
    }
}
