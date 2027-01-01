<?php

declare(strict_types=1);

namespace App\Application\RenewSitePlaces;

use App\Application\RenewSitePlaces\Component\RenewThem;
use App\Application\RenewSitePlaces\Data\RenewDueSitePlaces;
use App\Application\RenewSitePlaces\Data\SitePlacesRenewed;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the places on the owner's site made anew when it is time. */
final readonly class RenewSitePlaces
{
    /** @return Pipeline<RenewDueSitePlaces, SitePlacesRenewed, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RenewDueSitePlaces::class, 'Renew site places')
            ->pipe(RenewThem::class);
    }
}
