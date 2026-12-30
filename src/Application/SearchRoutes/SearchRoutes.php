<?php

declare(strict_types=1);

namespace App\Application\SearchRoutes;

use App\Application\SearchRoutes\Component\LookUpRoutes;
use App\Application\SearchRoutes\Data\RouteQuery;
use App\Application\SearchRoutes\Data\RoutesFound;
use App\Domain\InvalidValue;
use App\Domain\MapIsSilent;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: marked bike and hiking routes are looked up in the map. */
final readonly class SearchRoutes
{
    /** @return Pipeline<RouteQuery, RoutesFound, InvalidValue|MapIsSilent|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RouteQuery::class, 'Search routes')
            ->pipe(LookUpRoutes::class);
    }
}
