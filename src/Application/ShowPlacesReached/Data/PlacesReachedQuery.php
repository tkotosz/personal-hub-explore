<?php

declare(strict_types=1);

namespace App\Application\ShowPlacesReached\Data;

final readonly class PlacesReachedQuery
{
    /** @param ?list<string> $activities null: every activity */
    public function __construct(public ?array $activities = null)
    {
    }
}
