<?php

declare(strict_types=1);

namespace App\Application\RemoveSpotRoute;

use App\Application\RemoveSpotRoute\Component\ForgetRoute;
use App\Application\RemoveSpotRoute\Data\RouteToRemove;
use App\Application\ShownSpot;
use App\Domain\NoSuchSpot;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the line of a spot is taken away. The spot stays where it is. */
final readonly class RemoveSpotRoute
{
    /** @return Pipeline<RouteToRemove, ShownSpot, NoSuchSpot|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RouteToRemove::class, 'Remove spot route')
            ->pipe(ForgetRoute::class);
    }
}
