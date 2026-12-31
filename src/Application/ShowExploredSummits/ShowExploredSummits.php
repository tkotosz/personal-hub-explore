<?php

declare(strict_types=1);

namespace App\Application\ShowExploredSummits;

use App\Application\ShowExploredSummits\Component\ReadExploredSummits;
use App\Application\ShowExploredSummits\Data\ExploredSummitsQuery;
use App\Application\ShowExploredSummits\Data\ShownExploredSummits;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: every summit the owner was on, by an activity or by a photo. */
final readonly class ShowExploredSummits
{
    /** @return Pipeline<ExploredSummitsQuery, ShownExploredSummits, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ExploredSummitsQuery::class, 'Show explored summits')
            ->pipe(ReadExploredSummits::class);
    }
}
