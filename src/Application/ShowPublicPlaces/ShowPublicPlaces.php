<?php

declare(strict_types=1);

namespace App\Application\ShowPublicPlaces;

use App\Application\ShowPublicPlaces\Component\ReadPublicPlaces;
use App\Application\ShowPublicPlaces\Data\PublicPlacesQuery;
use App\Application\ShowPublicPlaces\Data\ShownPublicPlaces;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a visitor of the owner's site sees where the owner was. */
final readonly class ShowPublicPlaces
{
    /** @return Pipeline<PublicPlacesQuery, ShownPublicPlaces, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PublicPlacesQuery::class, 'Show public places')
            ->pipe(ReadPublicPlaces::class);
    }
}
