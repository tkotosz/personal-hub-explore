<?php

declare(strict_types=1);

namespace App\Application\SearchMap\Data;

final readonly class PlacesFound
{
    /** @param list<PlaceFound> $places the best match first */
    public function __construct(public array $places)
    {
    }
}
