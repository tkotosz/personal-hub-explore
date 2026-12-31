<?php

declare(strict_types=1);

namespace App\Application\ShowExploredSummits\Data;

use App\Domain\ExploredSummit;

final readonly class ShownExploredSummits
{
    /** @param list<ExploredSummit> $summits the one that was new most recently first, those not reached at the end */
    public function __construct(public array $summits)
    {
    }
}
