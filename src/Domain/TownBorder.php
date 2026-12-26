<?php

declare(strict_types=1);

namespace App\Domain;

/** A town with its border and its center: what it takes to say who was there. */
final readonly class TownBorder
{
    /** How close to its center one has been there: a town can own fields and villages many kilometers away. */
    private const float NEAR_METERS = 1000.0;
    /** Meters in one degree of latitude. */
    private const float METERS_PER_DEGREE = 111_195.0;

    /** @param ?array{float, float} $center latitude and longitude, in degrees */
    public function __construct(public Town $town, public ?array $center, public Outline $outline)
    {
    }

    /** Whether a place inside its border is close enough to have been there. Without a known center all of it is. */
    public function isReachedFrom(float $latitude, float $longitude): bool
    {
        if ($this->center === null) {
            return true;
        }
        $north = ($latitude - $this->center[0]) * self::METERS_PER_DEGREE;
        $east = ($longitude - $this->center[1]) * self::METERS_PER_DEGREE * cos(deg2rad($latitude));

        return $north * $north + $east * $east <= self::NEAR_METERS * self::NEAR_METERS;
    }
}
