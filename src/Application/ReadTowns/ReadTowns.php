<?php

declare(strict_types=1);

namespace App\Application\ReadTowns;

use App\Application\ReadTowns\Component\ReadNextCountry;
use App\Application\ReadTowns\Data\ReadDueTowns;
use App\Application\ReadTowns\Data\TownsRead;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the towns of the next country that is due read from the map. */
final readonly class ReadTowns
{
    /** @return Pipeline<ReadDueTowns, TownsRead, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReadDueTowns::class, 'Read towns')
            ->pipe(ReadNextCountry::class);
    }
}
