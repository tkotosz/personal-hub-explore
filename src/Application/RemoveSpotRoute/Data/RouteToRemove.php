<?php

declare(strict_types=1);

namespace App\Application\RemoveSpotRoute\Data;

final readonly class RouteToRemove
{
    public function __construct(
        /** The id of the spot. */
        public string $id,
    ) {
    }
}
