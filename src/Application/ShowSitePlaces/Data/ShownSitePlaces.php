<?php

declare(strict_types=1);

namespace App\Application\ShowSitePlaces\Data;

use App\Domain\SiteState;

final readonly class ShownSitePlaces
{
    /** @param ?SiteState $state null while the owner does not show them */
    public function __construct(public ?SiteState $state)
    {
    }
}
