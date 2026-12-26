<?php

declare(strict_types=1);

namespace App\Application\ShowRegions;

use App\Application\ShowRegions\Component\CountThem;
use App\Application\ShowRegions\Data\RegionsQuery;
use App\Application\ShowRegions\Data\ShownRegions;
use App\Domain\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: every region of a country with how much the owner was there, or one region. */
final readonly class ShowRegions
{
    /** @return Pipeline<RegionsQuery, ShownRegions, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RegionsQuery::class, 'Show regions')
            ->pipe(CountThem::class);
    }
}
