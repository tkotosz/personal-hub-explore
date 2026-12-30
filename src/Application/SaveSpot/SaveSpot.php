<?php

declare(strict_types=1);

namespace App\Application\SaveSpot;

use App\Application\SaveSpot\Component\CheckSpot;
use App\Application\SaveSpot\Component\KeepSpot;
use App\Application\SaveSpot\Data\SavedSpot;
use App\Application\SaveSpot\Data\SpotToSave;
use App\Domain\InvalidValue;
use App\Domain\NoSuchSpot;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a place the owner wants to visit is saved, or adds to the spot it is already. */
final readonly class SaveSpot
{
    /** @return Pipeline<SpotToSave, SavedSpot, InvalidValue|NoSuchSpot|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SpotToSave::class, 'Save spot')
            ->pipe(CheckSpot::class)
            ->pipe(KeepSpot::class);
    }
}
