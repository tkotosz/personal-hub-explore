<?php

declare(strict_types=1);

namespace App\Application\IgnoreSummitPhotos;

use App\Application\IgnoreSummitPhotos\Component\KeepWhetherPhotosCount;
use App\Application\IgnoreSummitPhotos\Data\PhotosOnSummit;
use App\Domain\ExploredSummit;
use App\Domain\NoSuchPlace;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner says that they were not on a summit their photos put them on, or takes it back. */
final readonly class IgnoreSummitPhotos
{
    /** @return Pipeline<PhotosOnSummit, ExploredSummit, NoSuchPlace|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PhotosOnSummit::class, 'Ignore summit photos')
            ->pipe(KeepWhetherPhotosCount::class);
    }
}
