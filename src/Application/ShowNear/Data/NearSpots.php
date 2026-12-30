<?php

declare(strict_types=1);

namespace App\Application\ShowNear\Data;

final readonly class NearSpots
{
    /** @param list<NearSpot> $spots the nearest first */
    public function __construct(public array $spots)
    {
    }
}
