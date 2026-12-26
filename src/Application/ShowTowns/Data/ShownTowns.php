<?php

declare(strict_types=1);

namespace App\Application\ShowTowns\Data;

use App\Application\TownNumbers;

final readonly class ShownTowns
{
    /** @param list<TownNumbers> $towns */
    public function __construct(public array $towns)
    {
    }
}
