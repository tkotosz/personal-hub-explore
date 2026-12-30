<?php

declare(strict_types=1);

namespace App\Application\ShowSpots\Data;

use App\Application\ShownSpot;

final readonly class ShownSpots
{
    /** @param list<ShownSpot> $spots the one saved last first */
    public function __construct(public array $spots)
    {
    }
}
