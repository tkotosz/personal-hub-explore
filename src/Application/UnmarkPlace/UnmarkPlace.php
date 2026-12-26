<?php

declare(strict_types=1);

namespace App\Application\UnmarkPlace;

use App\Application\UnmarkPlace\Component\RemoveMark;
use App\Application\UnmarkPlace\Data\PlaceToUnmark;
use App\Application\UnmarkPlace\Data\Unmarked;
use App\Domain\NoSuchPlace;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner takes back what they said about a place. */
final readonly class UnmarkPlace
{
    /** @return Pipeline<PlaceToUnmark, Unmarked, NoSuchPlace|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PlaceToUnmark::class, 'Unmark place')
            ->pipe(RemoveMark::class);
    }
}
