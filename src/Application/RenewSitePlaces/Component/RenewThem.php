<?php

declare(strict_types=1);

namespace App\Application\RenewSitePlaces\Component;

use App\Application\RenewSitePlaces\Data\RenewDueSitePlaces;
use App\Application\RenewSitePlaces\Data\SitePlacesRenewed;
use App\Application\SiteLayer;

final readonly class RenewThem
{
    public function __construct(private SiteLayer $layer)
    {
    }

    public function __invoke(RenewDueSitePlaces $command): SitePlacesRenewed
    {
        return new SitePlacesRenewed($this->layer->renewDue());
    }
}
