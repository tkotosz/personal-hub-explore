<?php

declare(strict_types=1);

namespace App\Application\ReadPeaks;

use App\Application\ReadPeaks\Component\ReadNextCountry;
use App\Application\ReadPeaks\Data\PeaksRead;
use App\Application\ReadPeaks\Data\ReadDuePeaks;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the peaks and passes of the next country that is due read from the map. */
final readonly class ReadPeaks
{
    /** @return Pipeline<ReadDuePeaks, PeaksRead, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReadDuePeaks::class, 'Read peaks')
            ->pipe(ReadNextCountry::class);
    }
}
