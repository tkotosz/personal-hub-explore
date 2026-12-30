<?php

declare(strict_types=1);

namespace App\Application\RemoveSpot;

use App\Application\RemoveSpot\Component\ForgetSpot;
use App\Application\RemoveSpot\Data\RemovedSpot;
use App\Application\RemoveSpot\Data\SpotToRemove;
use App\Domain\NoSuchSpot;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a spot is removed for good. */
final readonly class RemoveSpot
{
    /** @return Pipeline<SpotToRemove, RemovedSpot, NoSuchSpot|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SpotToRemove::class, 'Remove spot')
            ->pipe(ForgetSpot::class);
    }
}
