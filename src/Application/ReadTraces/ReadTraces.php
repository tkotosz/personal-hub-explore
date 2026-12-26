<?php

declare(strict_types=1);

namespace App\Application\ReadTraces;

use App\Application\ReadTraces\Component\LookUpNewOnes;
use App\Application\ReadTraces\Data\ReadDueTraces;
use App\Application\ReadTraces\Data\TracesRead;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the activities or the photos read when they are due, and where each one was kept. */
final readonly class ReadTraces
{
    /** @return Pipeline<ReadDueTraces, TracesRead, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReadDueTraces::class, 'Read traces')
            ->pipe(LookUpNewOnes::class);
    }
}
