<?php

declare(strict_types=1);

namespace App\Application\ShowSummits\Component;

use App\Application\ShowSummits\Data\ShownSummits;
use App\Application\ShowSummits\Data\SummitsQuery;
use App\Domain\Summit;
use App\Domain\Visits;

final readonly class ReadSummits
{
    public function __construct(private Visits $visits)
    {
    }

    public function __invoke(SummitsQuery $query): ShownSummits
    {
        return new ShownSummits(Summit::all(array_merge(...array_values($this->visits->summitsReached(null)))));
    }
}
