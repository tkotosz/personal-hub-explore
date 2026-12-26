<?php

declare(strict_types=1);

namespace App\Application\ShowStatus;

use App\Application\ShowStatus\Component\ReadStatus;
use App\Application\ShowStatus\Data\Status;
use App\Application\ShowStatus\Data\StatusQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: what has been read, what is still to come, and what can be filtered by. */
final readonly class ShowStatus
{
    /** @return Pipeline<StatusQuery, Status, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(StatusQuery::class, 'Show status')
            ->pipe(ReadStatus::class);
    }
}
