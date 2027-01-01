<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Where the owner was, from the days that count and from what they said by hand:
 *
 * - "I was not here" wins over every photo and activity: nothing of the place counts, for its country neither.
 *   Only a town is another matter: that they were not in it says nothing of its region.
 * - "I was here" makes a place visited without a day, and so are its region and its country.
 */
final readonly class Exploration
{
    /** @var array<string, list<VisitedDay>> by country */
    private array $inCountry;

    /** @var array<string, list<VisitedDay>> by region */
    private array $inRegion;

    /** @var array<string, TownDays> by town: the days it was reached, else those elsewhere in it */
    private array $inTown;

    /** @var array<string, Mark> by the place (`key()`) */
    private array $marks;

    /** @var list<Place> where the owner said they were, as far as the filter takes it */
    private array $told;

    /**
     * @param list<VisitedDay> $days
     * @param list<TownDays> $towns
     * @param list<Mark> $marks
     * @param array<string, true> $cities the ids of the towns that are a region too (`Towns::cities()`)
     */
    public function __construct(array $days, array $towns, array $marks, private array $cities, Filter $filter)
    {
        $byPlace = $told = [];
        foreach ($marks as $mark) {
            $byPlace[self::key($mark->place)] = $mark;
            if ($mark->been && $filter->takesMark($mark)) {
                $told[] = $mark->place;
            }
        }
        $this->marks = $byPlace;
        $this->told = $told;

        $inCountry = $inRegion = $inTown = [];
        foreach ($days as $day) {
            if ($this->isDenied(new Place($day->country, $day->region))) {
                continue;
            }
            $inCountry[$day->country->asString()][] = $day;
            if ($day->region !== null) {
                $inRegion[$day->region->asString()][] = $day;
            }
        }
        foreach ($towns as $town) {
            $id = self::key($town->place);
            if (!$this->isDenied($town->place) && ($town->reached || !isset($inTown[$id]))) {
                $inTown[$id] = $town;
            }
        }
        $this->inCountry = $inCountry;
        $this->inRegion = $inRegion;
        $this->inTown = $inTown;
    }

    public function country(CountryCode $country): Presence
    {
        $isTold = array_any($this->told, static fn (Place $place): bool => $place->country->equals($country));

        return Presence::during(
            $this->inCountry[$country->asString()] ?? [],
            $this->markOf(new Place($country)),
            $isTold,
        );
    }

    public function region(Region $region): Presence
    {
        if ($region->isWholeCountry()) {
            return $this->country($region->country);
        }
        $id = $region->id->asString();

        return Presence::during(
            $this->inRegion[$id] ?? [],
            $this->markOf(new Place($region->country, $region->id)),
            isset($this->regionsTold($region->country)[$id]),
        );
    }

    public function town(Town $town): Presence
    {
        $id = $town->id->asString();

        return Presence::inTown(
            $this->inTown[$id] ?? null,
            $this->markOf($town->place()),
            isset($this->townsTold($town->region->country)[$id]),
        );
    }

    /** Whether its days are those it was reached; if not, they are those elsewhere in it. */
    public function isReached(Town $town): bool
    {
        return ($this->inTown[$town->id->asString()] ?? null)?->reached === true;
    }

    public function visitedRegions(CountryCode $country): int
    {
        $regions = $this->regionsTold($country);
        foreach ($this->inCountry[$country->asString()] ?? [] as $day) {
            if ($day->region !== null) {
                $regions[$day->region->asString()] = true;
            }
        }

        return count($regions);
    }

    /** @return array<string, int> how many towns were visited in each region, by its id */
    public function visitedTowns(CountryCode $country): array
    {
        $regions = $this->townsTold($country);
        foreach ($this->inTown as $id => $town) {
            if ($town->isVisit() && $town->place->country->equals($country)) {
                $regions[$id] = $town->place->region?->asString() ?? '';
            }
        }

        return array_count_values($regions);
    }

    /** @return list<PlaceId> every town that was visited or passed */
    public function towns(): array
    {
        $ids = [];
        foreach ($this->told as $place) {
            $ids += $this->townsTold($place->country);
        }

        return array_map(PlaceId::fromTrusted(...), array_keys($ids + $this->inTown));
    }

    /** @return array<string, true> the regions of a country the owner said they were in, or in a town of */
    private function regionsTold(CountryCode $country): array
    {
        $regions = [];
        foreach ($this->told as $place) {
            if ($place->region !== null && $place->country->equals($country)) {
                $regions[$place->region->asString()] = true;
            }
        }

        return $regions;
    }

    /** @return array<string, string> the regions of the towns of a country the owner said they were in, by town */
    private function townsTold(CountryCode $country): array
    {
        $towns = [];
        foreach ($this->told as $place) {
            $id = $place->id()?->asString();
            if ($id === null || !$place->country->equals($country)) {
                continue;
            }
            if ($place->town !== null || isset($this->cities[$id])) {
                $towns[$id] = $place->region?->asString() ?? '';
            }
        }

        return $towns;
    }

    /** Whether they said of any country or region that they were not in it. */
    public function deniesSome(): bool
    {
        return array_any($this->marks, static fn (Mark $mark): bool => !$mark->been && $mark->place->town === null);
    }

    /** What was said about the place itself. A city that is a region and a town has one mark for both. */
    private function markOf(Place $place): ?Mark
    {
        return $this->marks[self::key($place)] ?? null;
    }

    /** Whether the owner was not in the place, or not in what it is a part of. */
    public function isDenied(Place $place): bool
    {
        return array_any(
            [new Place($place->country), new Place($place->country, $place->region), $place],
            fn (Place $around): bool => $this->markOf($around)?->been === false,
        );
    }

    /** A country without regions is a region with its own code, so the two are told apart. */
    private static function key(Place $place): string
    {
        return $place->id()?->asString() ?? 'country ' . $place->country->asString();
    }
}
