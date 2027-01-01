<?php

declare(strict_types=1);

namespace App\Application\SetSpotRoute\Data;

use App\Domain\Route;
use App\Domain\Uuid;

final readonly class FoundRoute
{
    public function __construct(public Uuid $spot, public Route $route)
    {
    }
}
