<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Component;

use App\Application\ShowOnSite\Data\PlacesOnSite;
use App\Application\ShowSitePlaces\Data\ShownSitePlaces;
use App\Application\SiteLayer;
use App\Domain\SiteMap;

/** Shown, they are made at once; when that is not possible yet the worker does it later. */
final readonly class KeepWhetherShown
{
    public function __construct(private SiteMap $site, private SiteLayer $layer)
    {
    }

    public function __invoke(PlacesOnSite $command): ShownSitePlaces
    {
        if ($command->shown) {
            $this->site->show();
            $this->layer->renew();
        } else {
            $this->site->hide();
        }

        return new ShownSitePlaces($this->site->state());
    }
}
