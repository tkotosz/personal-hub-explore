<?php

declare(strict_types=1);

namespace App\Application\ShowTownsReached;

use App\Application\ShowTownsReached\Component\ReadTownsReached;
use App\Application\ShowTownsReached\Data\ShownTownsReached;
use App\Application\ShowTownsReached\Data\TownsReachedQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the towns each activity reached, and which of them were new then. */
final readonly class ShowTownsReached
{
    /** @return Pipeline<TownsReachedQuery, ShownTownsReached, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TownsReachedQuery::class, 'Show towns reached')
            ->pipe(ReadTownsReached::class);
    }
}
