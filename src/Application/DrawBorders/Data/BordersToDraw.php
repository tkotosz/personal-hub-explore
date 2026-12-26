<?php

declare(strict_types=1);

namespace App\Application\DrawBorders\Data;

/** The border of a country, or those of its regions. */
final readonly class BordersToDraw
{
    public function __construct(public string $country, public bool $regions)
    {
    }
}
