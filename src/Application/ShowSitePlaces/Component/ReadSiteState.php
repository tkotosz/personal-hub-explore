<?php

declare(strict_types=1);

namespace App\Application\ShowSitePlaces\Component;

use App\Application\ShowSitePlaces\Data\ShownSitePlaces;
use App\Application\ShowSitePlaces\Data\SitePlacesQuery;
use App\Domain\SiteMap;

final readonly class ReadSiteState
{
    public function __construct(private SiteMap $site)
    {
    }

    public function __invoke(SitePlacesQuery $query): ShownSitePlaces
    {
        return new ShownSitePlaces($this->site->state());
    }
}
