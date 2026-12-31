<?php

declare(strict_types=1);

namespace App\Application\RenewSitePlaces\Data;

use App\Domain\SitePlaces;

final readonly class SitePlacesRenewed
{
    /** @param ?SitePlaces $places null: nothing was due */
    public function __construct(public ?SitePlaces $places)
    {
    }
}
