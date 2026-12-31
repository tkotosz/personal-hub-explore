<?php

declare(strict_types=1);

namespace App\Application\ShowSummits;

use App\Application\ShowSummits\Component\ReadSummits;
use App\Application\ShowSummits\Data\ShownSummits;
use App\Application\ShowSummits\Data\SummitsQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: every summit an activity reached. */
final readonly class ShowSummits
{
    /** @return Pipeline<SummitsQuery, ShownSummits, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SummitsQuery::class, 'Show summits')
            ->pipe(ReadSummits::class);
    }
}
