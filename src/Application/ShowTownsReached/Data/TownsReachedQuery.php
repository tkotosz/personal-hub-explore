<?php

declare(strict_types=1);

namespace App\Application\ShowTownsReached\Data;

final readonly class TownsReachedQuery
{
    /** @param ?list<string> $activities null: every activity */
    public function __construct(public ?array $activities = null)
    {
    }
}
