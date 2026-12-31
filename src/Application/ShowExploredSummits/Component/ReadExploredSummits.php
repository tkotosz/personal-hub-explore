<?php

declare(strict_types=1);

namespace App\Application\ShowExploredSummits\Component;

use App\Application\ExploredSummits;
use App\Application\ShowExploredSummits\Data\ExploredSummitsQuery;
use App\Application\ShowExploredSummits\Data\ShownExploredSummits;
use App\Domain\ExploredSummit;

final readonly class ReadExploredSummits
{
    public function __construct(private ExploredSummits $summits)
    {
    }

    public function __invoke(ExploredSummitsQuery $query): ShownExploredSummits
    {
        $summits = $this->summits->all();

        return new ShownExploredSummits($query->id === null ? $summits : array_values(array_filter(
            $summits,
            static fn (ExploredSummit $summit): bool => $summit->peak->id->asString() === $query->id,
        )));
    }
}
