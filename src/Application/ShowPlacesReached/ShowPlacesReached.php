<?php

declare(strict_types=1);

namespace App\Application\ShowPlacesReached;

use App\Application\ShowPlacesReached\Component\ReadPlacesReached;
use App\Application\ShowPlacesReached\Data\PlacesReachedQuery;
use App\Application\ShowPlacesReached\Data\ShownPlacesReached;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the towns and summits each activity reached, and which of them were new then. */
final readonly class ShowPlacesReached
{
    /** @return Pipeline<PlacesReachedQuery, ShownPlacesReached, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PlacesReachedQuery::class, 'Show places reached')
            ->pipe(ReadPlacesReached::class);
    }
}
