<?php

declare(strict_types=1);

namespace App\Application\ChangeSpot;

use App\Application\ChangeSpot\Component\ApplyChange;
use App\Application\ChangeSpot\Data\SpotChange;
use App\Application\ShownSpot;
use App\Domain\InvalidValue;
use App\Domain\NoSuchSpot;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: something of a spot is corrected, or the owner was there. */
final readonly class ChangeSpot
{
    /** @return Pipeline<SpotChange, ShownSpot, InvalidValue|NoSuchSpot|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SpotChange::class, 'Change spot')
            ->pipe(ApplyChange::class);
    }
}
