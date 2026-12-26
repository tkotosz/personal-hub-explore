<?php

declare(strict_types=1);

namespace App\Application\ShowRegions\Data;

use App\Application\RegionNumbers;

final readonly class ShownRegions
{
    /** @param list<RegionNumbers> $regions */
    public function __construct(public array $regions)
    {
    }
}
