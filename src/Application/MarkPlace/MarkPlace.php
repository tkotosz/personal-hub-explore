<?php

declare(strict_types=1);

namespace App\Application\MarkPlace;

use App\Application\MarkPlace\Component\CheckMark;
use App\Application\MarkPlace\Component\KeepMark;
use App\Application\MarkPlace\Data\PlaceToMark;
use App\Domain\InvalidValue;
use App\Domain\Mark;
use App\Domain\NoSuchPlace;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner says that they were somewhere, or that they were not. */
final readonly class MarkPlace
{
    /** @return Pipeline<PlaceToMark, Mark, InvalidValue|NoSuchPlace|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PlaceToMark::class, 'Mark place')
            ->pipe(CheckMark::class)
            ->pipe(KeepMark::class);
    }
}
