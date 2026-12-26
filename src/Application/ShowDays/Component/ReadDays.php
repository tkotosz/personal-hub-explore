<?php

declare(strict_types=1);

namespace App\Application\ShowDays\Component;

use App\Application\ShowDays\Data\DaysQuery;
use App\Application\ShowDays\Data\ShownDays;
use App\Domain\Exploration;
use App\Domain\InvalidValue;
use App\Domain\Marks;
use App\Domain\NoSuchPlace;
use App\Domain\RegionId;
use App\Domain\Regions;
use App\Domain\Visits;

/** One page of days; none in a region the owner said they were not in. */
final readonly class ReadDays
{
    private const int MOST = 200;

    public function __construct(private Regions $regions, private Visits $visits, private Marks $marks)
    {
    }

    public function __invoke(DaysQuery $query): ShownDays|InvalidValue|NoSuchPlace
    {
        $filter = $query->filter->filter();
        if ($filter instanceof InvalidValue) {
            return $filter;
        }
        $id = RegionId::from($query->region);
        $region = $id instanceof RegionId ? $this->regions->of($id) : null;
        if ($region === null) {
            return new NoSuchPlace();
        }
        $exploration = new Exploration($this->visits->days($filter, $region->country), $this->marks->all(), $filter);
        $total = $exploration->region($region)->days;

        return new ShownDays($total === 0 ? [] : $this->visits->daysIn(
            $region->id,
            $filter,
            max(0, min(self::MOST, $query->first)),
            max(0, $query->offset),
        ), $total);
    }
}
