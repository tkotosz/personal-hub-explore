<?php

declare(strict_types=1);

namespace App\Application\ShowSummitsStatus;

use App\Application\ShowSummitsStatus\Component\ReadSummitsStatus;
use App\Application\ShowSummitsStatus\Data\SummitsStatus;
use App\Application\ShowSummitsStatus\Data\SummitsStatusQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the countries whose peaks are known, and the activities that were in none of them. */
final readonly class ShowSummitsStatus
{
    /** @return Pipeline<SummitsStatusQuery, SummitsStatus, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SummitsStatusQuery::class, 'Show summits status')
            ->pipe(ReadSummitsStatus::class);
    }
}
