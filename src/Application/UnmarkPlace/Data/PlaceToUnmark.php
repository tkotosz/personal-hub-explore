<?php

declare(strict_types=1);

namespace App\Application\UnmarkPlace\Data;

final readonly class PlaceToUnmark
{
    public function __construct(
        /** A country's code, or the id of a region or a town. */
        public string $place,
    ) {
    }
}
