<?php

declare(strict_types=1);

namespace App\Application\ShowSummits\Data;

use App\Domain\Summit;

final readonly class ShownSummits
{
    /** @param list<Summit> $summits the one that was new most recently first */
    public function __construct(public array $summits)
    {
    }
}
