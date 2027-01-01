<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Data;

final readonly class PlacesOnSite
{
    public function __construct(
        /** False: they are taken off, and deleted. */
        public bool $shown,
    ) {
    }
}
