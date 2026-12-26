<?php

declare(strict_types=1);

namespace App\Domain;

/** A town as the map gives it: its region is not known yet. */
final readonly class TownOnMap
{
    /** @param ?array{float, float} $center latitude and longitude, in degrees; null when the map names none */
    public function __construct(
        public PlaceId $id,
        public string $name,
        public ?array $center,
        public Outline $outline,
    ) {
    }
}
