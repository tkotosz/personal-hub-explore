<?php

declare(strict_types=1);

namespace App\Application\ShowRegions\Component;

use App\Application\RegionNumbers;
use App\Application\ShowRegions\Data\RegionsQuery;
use App\Application\ShowRegions\Data\ShownRegions;
use App\Domain\Countries;
use App\Domain\CountryCode;
use App\Domain\Exploration;
use App\Domain\InvalidValue;
use App\Domain\Marks;
use App\Domain\Region;
use App\Domain\RegionId;
use App\Domain\Regions;
use App\Domain\Visits;

/** The days that count and the owner's marks, put together region by region. */
final readonly class CountThem
{
    public function __construct(
        private Countries $countries,
        private Regions $regions,
        private Visits $visits,
        private Marks $marks,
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
        $exploration = new Exploration($this->visits->days($filter, $country->code), $this->marks->all(), $filter);

        return new ShownRegions(array_map(
            static fn (Region $region): RegionNumbers => new RegionNumbers(
                $region,
                $country,
                $exploration->region($region),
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
        $id = RegionId::from($query->region ?? '');
        $region = $id instanceof RegionId ? $this->regions->of($id) : null;

        return $region === null ? [] : [$region];
    }
}
