<?php

declare(strict_types=1);

namespace App\Application\ShowSpots;

use App\Application\ShowSpots\Component\FindSpots;
use App\Application\ShowSpots\Data\ShownSpots;
use App\Application\ShowSpots\Data\SpotsQuery;
use App\Domain\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the places the owner wants to visit, or some of them. */
final readonly class ShowSpots
{
    /** @return Pipeline<SpotsQuery, ShownSpots, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SpotsQuery::class, 'Show spots')
            ->pipe(FindSpots::class);
    }
}
