<?php

declare(strict_types=1);

namespace App\Application\ShowTowns;

use App\Application\ShowTowns\Component\CountThem;
use App\Application\ShowTowns\Data\ShownTowns;
use App\Application\ShowTowns\Data\TownsQuery;
use App\Domain\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the towns of a region, those the owner was in, or one, with how much they were there. */
final readonly class ShowTowns
{
    /** @return Pipeline<TownsQuery, ShownTowns, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TownsQuery::class, 'Show towns')
            ->pipe(CountThem::class);
    }
}
