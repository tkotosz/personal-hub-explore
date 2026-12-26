<?php

declare(strict_types=1);

namespace App\Domain;

/** The part of the map between two latitudes and two longitudes, in degrees. */
final readonly class Area
{
    /** Meters in one degree of latitude. */
    private const float METERS_PER_DEGREE = 111_195.0;

    public function __construct(
        public float $south,
        public float $north,
        public float $west,
        public float $east,
    ) {
    }

    /**
     * The smallest one holding all of them.
     *
     * @param non-empty-list<array{float, float}> $points latitudes and longitudes, in degrees
     */
    public static function around(array $points): self
    {
        $latitudes = array_column($points, 0);
        $longitudes = array_column($points, 1);

        return new self(min($latitudes), max($latitudes), min($longitudes), max($longitudes));
    }

    /** At least so far to every side. */
    public function widenedBy(float $meters): self
    {
        $degrees = $meters / self::METERS_PER_DEGREE;
        $farthest = min(89.0, max(abs($this->south), abs($this->north)) + $degrees);
        $eastward = $degrees / cos(deg2rad($farthest));

        return new self(
            $this->south - $degrees,
            $this->north + $degrees,
            $this->west - $eastward,
            $this->east + $eastward,
        );
    }

    public function holds(float $latitude, float $longitude): bool
    {
        return $latitude >= $this->south && $latitude <= $this->north
            && $longitude >= $this->west && $longitude <= $this->east;
    }

    public function overlaps(self $other): bool
    {
        return $this->south <= $other->north && $this->north >= $other->south
            && $this->west <= $other->east && $this->east >= $other->west;
    }
}
