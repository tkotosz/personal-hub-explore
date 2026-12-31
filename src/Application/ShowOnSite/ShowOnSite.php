<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite;

use App\Application\ShowOnSite\Component\KeepWhetherShown;
use App\Application\ShowOnSite\Data\PlacesOnSite;
use App\Application\ShowSitePlaces\Data\ShownSitePlaces;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner shows the places on their site, or takes them off. */
final readonly class ShowOnSite
{
    /** @return Pipeline<PlacesOnSite, ShownSitePlaces, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PlacesOnSite::class, 'Show on site')
            ->pipe(KeepWhetherShown::class);
    }
}
