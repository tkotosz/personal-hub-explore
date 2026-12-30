<?php

declare(strict_types=1);

namespace App\Application\SearchRoutes\Data;

use App\Domain\RouteOnMap;

final readonly class RoutesFound
{
    /** @param list<RouteOnMap> $routes by name */
    public function __construct(public array $routes)
    {
    }
}
