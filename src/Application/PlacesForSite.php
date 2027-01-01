<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Countries;
use App\Domain\Country;
use App\Domain\DayThere;
use App\Domain\Exploration;
use App\Domain\ExploredSummit;
use App\Domain\Filter;
use App\Domain\Peak;
use App\Domain\Place;
use App\Domain\PlaceFinder;
use App\Domain\PlaceId;
use App\Domain\Region;
use App\Domain\Regions;
use App\Domain\SimplerShape;
use App\Domain\SiteArea;
use App\Domain\SitePlaces;
use App\Domain\SiteSummit;
use App\Domain\Source;
use App\Domain\Town;
use App\Domain\Towns;
use App\Domain\Visit;
use App\Domain\Visits;

/**
 * What the owner's site is told of where they were: what the hub counts as visited, by the days a filter lets through
 * and the owner's marks. Towns they only passed are not in it. Nor is a summit in a country or region they said they
 * were not in, or one that only what was there reached: many are on a border, and count from some steps away.
 */
final readonly class PlacesForSite
{
    private const float COUNTRY_METERS = 1000.0;
    private const float REGION_METERS = 500.0;
    private const float TOWN_METERS = 100.0;

    public function __construct(
        private Countries $countries,
        private Regions $regions,
        private Towns $towns,
        private Explored $explored,
        private ExploredSummits $summits,
        private PlaceFinder $finder,
        private Visits $visits,
    ) {
    }

    /** Each by name, never by when the owner was there. */
    public function by(Filter $filter): SitePlaces
    {
        $exploration = $this->explored->by($filter);
        $visited = static fn (Country $country): bool => $exploration->country($country->code)->visited;
        $countries = array_values(array_filter($this->countries->all(), $visited));
        $regions = array_filter(
            array_merge(...array_map(fn (Country $country): array => $this->regions->in($country->code), $countries)),
            static fn (Region $region): bool => $exploration->region($region)->visited,
        );
        $towns = array_filter(
            $this->towns->of($exploration->towns()),
            static fn (Town $town): bool => $exploration->town($town)->visited,
        );
        $id = static fn (Region|Town $place): PlaceId => $place->id;
        $regionShapes = $this->regions->shapes(array_values(array_map($id, $regions)));
        $townShapes = $this->towns->shapes(array_values(array_map($id, $towns)));

        return new SitePlaces(
            self::byName(array_map(static fn (Country $country): SiteArea => self::area(
                $country->name,
                $exploration->country($country->code)->days,
                $country->outline->encoded(),
                self::COUNTRY_METERS,
            ), $countries)),
            self::byName(array_map(static fn (Region $region): SiteArea => self::area(
                $region->name,
                $exploration->region($region)->days,
                $regionShapes[$region->id->asString()] ?? [],
                self::REGION_METERS,
            ), $regions)),
            self::byName(array_map(static fn (Town $town): SiteArea => self::area(
                $town->name,
                $exploration->town($town)->days,
                $townShapes[$town->id->asString()] ?? [],
                self::TOWN_METERS,
            ), $towns)),
            $this->summits($filter, $exploration),
        );
    }

    /** @return list<SiteSummit> */
    private function summits(Filter $filter, Exploration $exploration): array
    {
        $summits = array_map(
            static fn (ExploredSummit $summit): SiteSummit => SiteSummit::of($summit->peak),
            $this->withoutDenied(array_values(array_filter(
                $this->summits->by($filter),
                // not those only photos reached that do not count
                static fn (ExploredSummit $summit): bool => $summit->isReached(),
            )), $exploration),
        );
        usort($summits, static fn (SiteSummit $a, SiteSummit $b): int
            => [$a->name, $a->latitude, $a->longitude] <=> [$b->name, $b->latitude, $b->longitude]);

        return $summits;
    }

    /**
     * The borders are large, so they are only read when the owner said of some place that they were not there.
     *
     * @param list<ExploredSummit> $summits
     * @return list<ExploredSummit>
     */
    private function withoutDenied(array $summits, Exploration $exploration): array
    {
        if (!$exploration->deniesSome()) {
            return $summits;
        }
        $days = array_merge(...array_map(static fn (ExploredSummit $summit): array => $summit->days, $summits));
        $denied = [];
        foreach (Source::cases() as $source) {
            $ids = array_merge(...array_map(static fn (DayThere $day): array => self::idsOf($source, $day), $days));
            $denied[$source->value] = array_filter(
                $this->visits->of($source, array_values(array_unique($ids))),
                static fn (array $visits): bool => self::areDenied($visits, $exploration),
            );
        }
        // something that was elsewhere too reached it, or something that was in no place at all
        $counts = static fn (DayThere $day): bool => array_any(Source::cases(), static fn (Source $source): bool
            => array_diff(self::idsOf($source, $day), array_keys($denied[$source->value])) !== []);

        return array_values(array_filter($summits, fn (ExploredSummit $summit): bool
            => array_any($summit->days, $counts) && !self::areDenied($this->placesOf($summit->peak), $exploration)));
    }

    /** @return list<string> */
    private static function idsOf(Source $source, DayThere $day): array
    {
        return $source === Source::Activity ? $day->activities : $day->photos;
    }

    /** @return list<Visit> */
    private function placesOf(Peak $peak): array
    {
        return $this->finder->find([[$peak->position->latitude, $peak->position->longitude]])->visits;
    }

    /**
     * Whether the owner was in none of these places; they say nothing when there are none.
     *
     * @param list<Visit> $places
     */
    private static function areDenied(array $places, Exploration $exploration): bool
    {
        return $places !== [] && array_all(
            $places,
            static fn (Visit $there): bool => $exploration->isDenied(new Place($there->country, $there->region)),
        );
    }

    /** @param list<string> $rings */
    private static function area(string $name, int $days, array $rings, float $meters): SiteArea
    {
        return new SiteArea($name, SiteArea::strengthOf($days), SimplerShape::of($rings, $meters));
    }

    /**
     * @param array<SiteArea> $areas
     * @return list<SiteArea>
     */
    private static function byName(array $areas): array
    {
        usort($areas, static fn (SiteArea $a, SiteArea $b): int => [$a->name, $a->shape] <=> [$b->name, $b->shape]);

        return $areas;
    }
}
