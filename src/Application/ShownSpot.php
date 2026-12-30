<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Spot;

/** A spot, with the name of the country it is in. */
final readonly class ShownSpot
{
    public function __construct(public Spot $spot, public ?string $country)
    {
    }
}
