<?php

declare(strict_types=1);

namespace App\Application\SetSpotRoute\Data;

use App\Domain\Route;
use App\Domain\Spot;

final readonly class FoundRoute
{
    public function __construct(public Spot $spot, public Route $route)
    {
    }
}
