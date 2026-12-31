<?php

declare(strict_types=1);

namespace App\Application\ShowPlacesReached\Data;

use App\Domain\Town;
use App\Domain\TownReached;

final readonly class ShownPlacesReached
{
    /**
     * @param bool $isCurrent false while they are looked up again in other borders, or were never looked up
     * @param array<string, list<array{TownReached, Town}>> $activities by the activity's id, in the order it went
     *     into the towns; one that is left out was not looked up yet
     */
    public function __construct(public bool $isCurrent, public array $activities)
    {
    }
}
