<?php

declare(strict_types=1);

namespace App\Application\SetSpotRoute;

use App\Application\SetSpotRoute\Component\FindRoute;
use App\Application\SetSpotRoute\Component\KeepRoute;
use App\Application\SetSpotRoute\Data\RouteToSet;
use App\Application\ShownSpot;
use App\Domain\InvalidValue;
use App\Domain\MapIsSilent;
use App\Domain\NoSuchSpot;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a spot that is a way to go gets its line, in place of the one it had. */
final readonly class SetSpotRoute
{
    /** @return Pipeline<RouteToSet, ShownSpot, InvalidValue|NoSuchSpot|MapIsSilent|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RouteToSet::class, 'Set spot route')
            ->pipe(FindRoute::class)
            ->pipe(KeepRoute::class);
    }
}
