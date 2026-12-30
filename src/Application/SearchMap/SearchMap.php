<?php

declare(strict_types=1);

namespace App\Application\SearchMap;

use App\Application\SearchMap\Component\LookUp;
use App\Application\SearchMap\Data\MapQuery;
use App\Application\SearchMap\Data\PlacesFound;
use App\Domain\InvalidValue;
use App\Domain\MapIsSilent;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a place is looked up in the map by its name. */
final readonly class SearchMap
{
    /** @return Pipeline<MapQuery, PlacesFound, InvalidValue|MapIsSilent|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MapQuery::class, 'Search map')
            ->pipe(LookUp::class);
    }
}
