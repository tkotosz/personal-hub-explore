<?php

declare(strict_types=1);

namespace App\Application\ShowNear\Data;

use App\Application\ShownSpot;
use App\Domain\Near;

final readonly class NearSpot
{
    public function __construct(public ShownSpot $spot, public Near $near)
    {
    }
}
