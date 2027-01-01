<?php

declare(strict_types=1);

namespace App\Application\ShowPublicPlaces\Component;

use App\Application\ShowPublicPlaces\Data\PublicPlacesQuery;
use App\Application\ShowPublicPlaces\Data\ShownPublicPlaces;
use App\Domain\SiteMap;

/** The copy made for the site and nothing else: it must never depend on what the hub knows. */
final readonly class ReadPublicPlaces
{
    public function __construct(private SiteMap $site)
    {
    }

    public function __invoke(PublicPlacesQuery $query): ShownPublicPlaces
    {
        return new ShownPublicPlaces($this->site->places());
    }
}
