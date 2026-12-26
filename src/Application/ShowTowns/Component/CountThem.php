<?php

declare(strict_types=1);

namespace App\Application\ShowTowns\Component;

use App\Application\Explored;
use App\Application\ShowTowns\Data\ShownTowns;
use App\Application\ShowTowns\Data\TownsQuery;
use App\Application\TownNumbers;
use App\Domain\Countries;
use App\Domain\Exploration;
use App\Domain\Filter;
use App\Domain\InvalidValue;
use App\Domain\PlaceId;
use App\Domain\Town;
use App\Domain\Towns;

/** The days that count and the owner's marks, put together town by town. */
final readonly class CountThem
{
    public function __construct(private Countries $countries, private Towns $towns, private Explored $explored)
    {
    }

    public function __invoke(TownsQuery $query): ShownTowns|InvalidValue
    {
        $filter = $query->filter->filter();
        if ($filter instanceof InvalidValue) {
            return $filter;
        }

        return new ShownTowns(match (true) {
            $query->region !== null => $this->ofOneCountry($filter, $this->towns->in(...), $query->region),
            $query->town !== null => $this->ofOneCountry(
                $filter,
                fn (PlaceId $id): array => $this->towns->of([$id]),
                $query->town,
            ),
            default => $this->seen($filter),
        });
    }

    /**
     * @param callable(PlaceId): list<Town> $find
     * @return list<TownNumbers> none when it is no id
     */
    private function ofOneCountry(Filter $filter, callable $find, string $id): array
    {
        $id = PlaceId::from($id);
        $towns = $id instanceof PlaceId ? $find($id) : [];

        return $towns === []
            ? []
            : $this->count($towns, $this->explored->by($filter, $towns[0]->region->country));
    }

    /** @return list<TownNumbers> the latest first day at the top; one without days is only marked, and at the end */
    private function seen(Filter $filter): array
    {
        $exploration = $this->explored->by($filter);
        $shown = $this->count($this->towns->of($exploration->towns()), $exploration);
        // by name already, and the sort keeps that order between equals
        usort($shown, static fn (TownNumbers $a, TownNumbers $b): int => $b->presence->firstDay?->asString()
            <=> $a->presence->firstDay?->asString());

        return $shown;
    }

    /**
     * @param list<Town> $towns
     * @return list<TownNumbers>
     */
    private function count(array $towns, Exploration $exploration): array
    {
        $shown = [];
        foreach ($towns as $town) {
            $country = $this->countries->of($town->region->country);
            if ($country !== null) {
                $shown[] = new TownNumbers($town, $country, $exploration->town($town));
            }
        }

        return $shown;
    }
}
