<?php

declare(strict_types=1);

namespace App\Application\ReadRegions;

use App\Application\ReadRegions\Component\ReadNextCountry;
use App\Application\ReadRegions\Data\ReadDueRegions;
use App\Application\ReadRegions\Data\RegionsRead;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the regions of the next country that is due read from the map. */
final readonly class ReadRegions
{
    /** @return Pipeline<ReadDueRegions, RegionsRead, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReadDueRegions::class, 'Read regions')
            ->pipe(ReadNextCountry::class);
    }
}
