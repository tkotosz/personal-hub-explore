<?php

declare(strict_types=1);

namespace App\Application\ShowPeaks;

use App\Application\ShowPeaks\Component\ReadPeaksOf;
use App\Application\ShowPeaks\Data\PeaksQuery;
use App\Application\ShowPeaks\Data\ShownPeaks;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the peaks of a country, those reached and those still to reach. */
final readonly class ShowPeaks
{
    /** @return Pipeline<PeaksQuery, ShownPeaks, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PeaksQuery::class, 'Show peaks')
            ->pipe(ReadPeaksOf::class);
    }
}
