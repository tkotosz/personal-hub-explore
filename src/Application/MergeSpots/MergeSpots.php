<?php

declare(strict_types=1);

namespace App\Application\MergeSpots;

use App\Application\MergeSpots\Component\MergeThem;
use App\Application\MergeSpots\Data\SpotsToMerge;
use App\Application\ShownSpot;
use App\Domain\InvalidValue;
use App\Domain\NoSuchSpot;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: two spots that turned out to be one place become one. */
final readonly class MergeSpots
{
    /** @return Pipeline<SpotsToMerge, ShownSpot, InvalidValue|NoSuchSpot|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SpotsToMerge::class, 'Merge spots')
            ->pipe(MergeThem::class);
    }
}
