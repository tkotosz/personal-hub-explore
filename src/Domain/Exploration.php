<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Where the owner was, from the days that count and from what they said by hand:
 *
 * - "I was not here" wins over every photo and activity: nothing of the place counts, for its country neither.
 * - "I was here" makes a place visited without a day, and a region its country.
 */
final readonly class Exploration
{
    /** @var array<string, list<VisitedDay>> by country */
    private array $inCountry;

    /** @var array<string, list<VisitedDay>> by region */
    private array $inRegion;

    /** @var array<string, Mark> by the id of the region or the code of the country (`key()`) */
    private array $marks;

    /**
     * @param list<VisitedDay> $days
     * @param list<Mark> $marks
     */
    public function __construct(array $days, array $marks, private Filter $filter)
    {
        $byPlace = [];
        foreach ($marks as $mark) {
            $byPlace[self::key($mark->country, $mark->region)] = $mark;
        }
        $this->marks = $byPlace;

        $inCountry = $inRegion = [];
        foreach ($days as $day) {
            if ($this->isDenied($day->country, null) || $this->isDenied($day->country, $day->region)) {
                continue;
            }
            $inCountry[$day->country->asString()][] = $day;
            if ($day->region !== null) {
                $inRegion[$day->region->asString()][] = $day;
            }
        }
        $this->inCountry = $inCountry;
        $this->inRegion = $inRegion;
    }

    public function country(CountryCode $country): Presence
    {
        $mark = $this->marks[self::key($country, null)] ?? null;

        return Presence::during(
            $this->inCountry[$country->asString()] ?? [],
            $mark,
            $this->regionsToldOf($country) !== [] || $this->isTold($mark),
        );
    }

    public function region(Region $region): Presence
    {
        if ($region->isWholeCountry()) {
            return $this->country($region->country);
        }
        $mark = $this->marks[self::key($region->country, $region->id)] ?? null;

        return Presence::during($this->inRegion[$region->id->asString()] ?? [], $mark, $this->isTold($mark));
    }

    public function visitedRegions(CountryCode $country): int
    {
        $regions = $this->regionsToldOf($country);
        foreach ($this->inCountry[$country->asString()] ?? [] as $day) {
            if ($day->region !== null) {
                $regions[$day->region->asString()] = true;
            }
        }

        return count($regions);
    }

    /** @return array<string, true> the regions of a country the owner said they were in */
    private function regionsToldOf(CountryCode $country): array
    {
        $told = [];
        foreach ($this->marks as $mark) {
            if ($mark->region !== null && $mark->country->equals($country) && $this->isTold($mark)) {
                $told[$mark->region->asString()] = true;
            }
        }

        return $told;
    }

    private function isTold(?Mark $mark): bool
    {
        return $mark !== null && $mark->been && $this->filter->takesMark($mark);
    }

    private function isDenied(CountryCode $country, ?RegionId $region): bool
    {
        return ($this->marks[self::key($country, $region)] ?? null)?->been === false;
    }

    /** A country without regions is a region with its own code, so the two are told apart. */
    private static function key(CountryCode $country, ?RegionId $region): string
    {
        return $region === null ? 'country ' . $country->asString() : $region->asString();
    }
}
