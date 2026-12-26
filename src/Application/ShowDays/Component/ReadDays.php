<?php

declare(strict_types=1);

namespace App\Application\ShowDays\Component;

use App\Application\Explored;
use App\Application\ShowDays\Data\DaysQuery;
use App\Application\ShowDays\Data\ShownDays;
use App\Domain\Filter;
use App\Domain\InvalidValue;
use App\Domain\NoSuchPlace;
use App\Domain\PlaceId;
use App\Domain\Regions;
use App\Domain\Towns;
use App\Domain\Visits;

/** One page of days; none in a place the owner said they were not in. */
final readonly class ReadDays
{
    private const int MOST = 200;

    public function __construct(
        private Regions $regions,
        private Towns $towns,
        private Visits $visits,
        private Explored $explored,
    ) {
    }

    public function __invoke(DaysQuery $query): ShownDays|InvalidValue|NoSuchPlace
    {
        $filter = $query->filter->filter();
        if ($filter instanceof InvalidValue) {
            return $filter;
        }
        $id = PlaceId::from($query->town ?? $query->region ?? '');
        if (!$id instanceof PlaceId) {
            return new NoSuchPlace();
        }
        $first = max(0, min(self::MOST, $query->first));
        $offset = max(0, $query->offset);

        return $query->town === null
            ? $this->inRegion($id, $filter, $first, $offset)
            : $this->inTown($id, $filter, $first, $offset);
    }

    private function inRegion(PlaceId $id, Filter $filter, int $first, int $offset): ShownDays|NoSuchPlace
    {
        $region = $this->regions->of($id);
        if ($region === null) {
            return new NoSuchPlace();
        }
        $total = $this->explored->by($filter, $region->country)->region($region)->days;

        return new ShownDays($total === 0 ? [] : $this->visits->daysIn($id, $filter, $first, $offset), $total);
    }

    private function inTown(PlaceId $id, Filter $filter, int $first, int $offset): ShownDays|NoSuchPlace
    {
        $town = array_first($this->towns->of([$id]));
        if ($town === null) {
            return new NoSuchPlace();
        }
        $exploration = $this->explored->by($filter, $town->region->country);
        $total = $exploration->town($town)->days;

        return new ShownDays($total === 0 ? [] : $this->visits->daysInTown(
            $id,
            $exploration->isReached($town),
            $filter,
            $first,
            $offset,
        ), $total);
    }
}
