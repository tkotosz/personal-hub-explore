<?php

declare(strict_types=1);

namespace App\Application\ShowPlacesReached\Data;

use App\Domain\SummitReached;
use App\Domain\Town;
use App\Domain\TownReached;

/** What one activity reached. */
final readonly class ActivityPlaces
{
    /**
     * @param list<array{TownReached, Town}> $towns in the order it went into them
     * @param list<SummitReached> $summits in the order it reached them
     */
    public function __construct(public array $towns, public array $summits)
    {
    }
}
