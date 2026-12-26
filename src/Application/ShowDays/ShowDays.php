<?php

declare(strict_types=1);

namespace App\Application\ShowDays;

use App\Application\ShowDays\Component\ReadDays;
use App\Application\ShowDays\Data\DaysQuery;
use App\Application\ShowDays\Data\ShownDays;
use App\Domain\InvalidValue;
use App\Domain\NoSuchPlace;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the days the owner was in a region, the latest first, with what they did there. */
final readonly class ShowDays
{
    /** @return Pipeline<DaysQuery, ShownDays, InvalidValue|NoSuchPlace|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DaysQuery::class, 'Show days')
            ->pipe(ReadDays::class);
    }
}
