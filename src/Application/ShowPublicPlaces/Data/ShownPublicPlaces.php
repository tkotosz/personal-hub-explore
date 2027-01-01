<?php

declare(strict_types=1);

namespace App\Application\ShowPublicPlaces\Data;

use App\Domain\SitePlaces;

final readonly class ShownPublicPlaces
{
    /** @param ?SitePlaces $places null while the owner does not show them */
    public function __construct(public ?SitePlaces $places)
    {
    }
}
