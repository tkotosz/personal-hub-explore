<?php

declare(strict_types=1);

namespace App\Application\ShowSitePlaces;

use App\Application\ShowSitePlaces\Component\ReadSiteState;
use App\Application\ShowSitePlaces\Data\ShownSitePlaces;
use App\Application\ShowSitePlaces\Data\SitePlacesQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner sees whether their site shows the places, and how many. */
final readonly class ShowSitePlaces
{
    /** @return Pipeline<SitePlacesQuery, ShownSitePlaces, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SitePlacesQuery::class, 'Show site places')
            ->pipe(ReadSiteState::class);
    }
}
