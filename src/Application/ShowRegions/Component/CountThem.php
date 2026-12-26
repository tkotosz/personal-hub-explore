<?php

declare(strict_types=1);

namespace App\Application\ShowRegions\Component;

use App\Application\Explored;
use App\Application\RegionNumbers;
use App\Application\ShowRegions\Data\RegionsQuery;
use App\Application\ShowRegions\Data\ShownRegions;
use App\Domain\Countries;
use App\Domain\CountryCode;
use App\Domain\InvalidValue;
use App\Domain\PlaceId;
use App\Domain\Region;
use App\Domain\Regions;
use App\Domain\Towns;

/** The days that count and the owner's marks, put together region by region. */
final readonly class CountThem
{
    public function __construct(
        private Countries $countries,
        private Regions $regions,
        private Towns $towns,
        private Explored $explored,
    ) {
    }

    public function __invoke(RegionsQuery $query): ShownRegions|InvalidValue
    {
        $filter = $query->filter->filter();
        if ($filter instanceof InvalidValue) {
            return $filter;
        }
        $regions = $this->wanted($query);
        $country = $regions === [] ? null : $this->countries->of($regions[0]->country);
        if ($country === null) {
            return new ShownRegions([]);
        }
        $exploration = $this->explored->by($filter, $country->code);
        $towns = $this->towns->counts()[$country->code->asString()] ?? null;
        $visitedTowns = $exploration->visitedTowns($country->code);

        return new ShownRegions(array_map(
            static fn (Region $region): RegionNumbers => new RegionNumbers(
                $region,
                $country,
                $exploration->region($region),
                $towns === null ? null : $towns[$region->id->asString()] ?? 0,
                $visitedTowns[$region->id->asString()] ?? 0,
            ),
            $regions,
        ));
    }

    /** @return list<Region> of one country */
    private function wanted(RegionsQuery $query): array
    {
        if ($query->country !== null) {
            $code = CountryCode::from($query->country);

            return $code instanceof CountryCode ? $this->regions->in($code) : [];
        }
        $id = PlaceId::from($query->region ?? '');
        $region = $id instanceof PlaceId ? $this->regions->of($id) : null;

        return $region === null ? [] : [$region];
    }
}
