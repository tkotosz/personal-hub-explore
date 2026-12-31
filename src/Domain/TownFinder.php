<?php

declare(strict_types=1);

namespace App\Domain;

use Safe\DateTimeImmutable;

/**
 * Says in which towns a route or a photo was: those whose border it was inside of, and which of them it reached.
 * The way between two points of a route is looked at every few meters.
 *
 * All towns are too many to hold, so they are read for one square of the map at a time, and the last squares
 * stay. The towns of a country lie side by side: a place is in one of them at most.
 */
final class TownFinder
{
    private const float STEP_METERS = 25.0;
    /** Meters in one degree of latitude. */
    private const float METERS_PER_DEGREE = 111_195.0;
    private const float SQUARE_DEGREES = 0.25;
    private const int SQUARES_KEPT = 150;

    private string $version = '';

    /** @var array<string, list<array{Area, TownBorder}>> by square */
    private array $squares = [];

    public function __construct(private readonly Towns $kept)
    {
    }

    /**
     * @param list<list<array{float, float, int}>> $lines latitudes and longitudes in degrees, and when, in seconds;
     *     nothing is known of the way from one line to the next
     * @return list<TownVisit> each town once, in the order they were entered
     */
    public function find(array $lines): array
    {
        $version = $this->kept->version();
        if ($version !== $this->version) {
            $this->version = $version;
            $this->squares = [];
        }
        if ($version === '') {
            return [];
        }
        $towns = $entered = $reached = [];
        $current = null;
        foreach ($lines as $line) {
            foreach (self::steps($line) as [$latitude, $longitude, $time]) {
                // the next step is mostly in the town the one before was in
                if ($current === null || !$current->outline->holds($latitude, $longitude)) {
                    $current = $this->at($latitude, $longitude);
                }
                if ($current !== null) {
                    $id = $current->town->id->asString();
                    $towns[$id] = $current->town;
                    $entered[$id] ??= $time;
                    if (!isset($reached[$id]) && $current->isReachedFrom($latitude, $longitude)) {
                        $reached[$id] = $time;
                    }
                }
            }
        }

        $at = static fn (int $time): DateTimeImmutable => new DateTimeImmutable("@$time");

        return array_map(static fn (Town $town, string $id): TownVisit => new TownVisit(
            $town->place(),
            $at($entered[$id]),
            isset($reached[$id]) ? $at($reached[$id]) : null,
        ), $towns, array_keys($towns));
    }

    /**
     * @param list<array{float, float, int}> $line
     * @return iterable<array{float, float, int}> its points, and some between two that are far from each other
     */
    private static function steps(array $line): iterable
    {
        $last = null;
        foreach ($line as $point) {
            if ($last !== null) {
                $north = $point[0] - $last[0];
                $east = $point[1] - $last[1];
                $seconds = $point[2] - $last[2];
                $meters = self::METERS_PER_DEGREE * sqrt($north ** 2 + ($east * cos(deg2rad($point[0]))) ** 2);
                $count = (int) ceil($meters / self::STEP_METERS);
                for ($i = 1; $i < $count; ++$i) {
                    yield [
                        $last[0] + $north * $i / $count,
                        $last[1] + $east * $i / $count,
                        $last[2] + (int) round($seconds * $i / $count),
                    ];
                }
            }
            yield $point;
            $last = $point;
        }
    }

    private function at(float $latitude, float $longitude): ?TownBorder
    {
        $south = floor($latitude / self::SQUARE_DEGREES);
        $west = floor($longitude / self::SQUARE_DEGREES);
        foreach ($this->squares["$south $west"] ??= $this->square($south, $west) as [$area, $border]) {
            if ($area->holds($latitude, $longitude) && $border->outline->holds($latitude, $longitude)) {
                return $border;
            }
        }

        return null;
    }

    /** @return list<array{Area, TownBorder}> */
    private function square(float $south, float $west): array
    {
        if (count($this->squares) >= self::SQUARES_KEPT) {
            array_shift($this->squares);
        }

        return array_map(
            static fn (TownBorder $border): array => [$border->outline->area(), $border],
            $this->kept->near(new Area(
                $south * self::SQUARE_DEGREES,
                ($south + 1) * self::SQUARE_DEGREES,
                $west * self::SQUARE_DEGREES,
                ($west + 1) * self::SQUARE_DEGREES,
            )),
        );
    }
}
