<?php

declare(strict_types=1);

namespace App\Application\ShowNear;

use App\Application\ShowNear\Component\FindNear;
use App\Application\ShowNear\Data\NearQuery;
use App\Application\ShowNear\Data\NearSpots;
use App\Domain\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: which spots are near one, to find those that make one trip. */
final readonly class ShowNear
{
    /** @return Pipeline<NearQuery, NearSpots, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NearQuery::class, 'Show near')
            ->pipe(FindNear::class);
    }
}
