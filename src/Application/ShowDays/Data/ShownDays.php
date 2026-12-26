<?php

declare(strict_types=1);

namespace App\Application\ShowDays\Data;

use App\Domain\DayThere;

final readonly class ShownDays
{
    /**
     * @param list<DayThere> $days
     * @param int $total of all pages
     */
    public function __construct(public array $days, public int $total)
    {
    }
}
