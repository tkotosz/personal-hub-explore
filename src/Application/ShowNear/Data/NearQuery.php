<?php

declare(strict_types=1);

namespace App\Application\ShowNear\Data;

final readonly class NearQuery
{
    public function __construct(
        /** The id of the spot. */
        public string $id,
        public float $withinMeters,
    ) {
    }
}
