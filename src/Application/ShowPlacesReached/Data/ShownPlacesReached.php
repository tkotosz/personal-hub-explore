<?php

declare(strict_types=1);

namespace App\Application\ShowPlacesReached\Data;

final readonly class ShownPlacesReached
{
    /**
     * @param bool $isCurrent false while they are looked up again after a border or a peak changed, or were never
     *     looked up, and until the towns and peaks of every country that was asked for were read once
     * @param array<string, ActivityPlaces> $activities by the activity's id; one that is left out was not looked up yet
     */
    public function __construct(public bool $isCurrent, public array $activities)
    {
    }
}
