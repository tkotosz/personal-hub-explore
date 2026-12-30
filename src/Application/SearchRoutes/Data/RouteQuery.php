<?php

declare(strict_types=1);

namespace App\Application\SearchRoutes\Data;

final readonly class RouteQuery
{
    /** @param list<array{float, float}> $near latitudes and longitudes of places it goes by */
    public function __construct(
        /** A part of its name, or its short name. */
        public string $words,
        public array $near,
    ) {
    }
}
