<?php

declare(strict_types=1);

namespace App\Application\ShowCountries\Component;

use App\Application\CountryNumbers;
use App\Application\Explored;
use App\Application\ShowCountries\Data\CountriesQuery;
use App\Application\ShowCountries\Data\ShownCountries;
use App\Domain\Countries;
use App\Domain\Country;
use App\Domain\CountryCode;
use App\Domain\Exploration;
use App\Domain\InvalidValue;
use App\Domain\Regions;
use App\Domain\Towns;

/** The days that count and the owner's marks, put together country by country. */
final readonly class CountThem
{
    public function __construct(
        private Countries $countries,
        private Regions $regions,
        private Towns $towns,
        private Explored $explored,
    ) {
    }

    public function __invoke(CountriesQuery $query): ShownCountries|InvalidValue
    {
        $filter = $query->filter->filter();
        if ($filter instanceof InvalidValue) {
            return $filter;
        }
        $code = $query->code === null ? null : CountryCode::from($query->code);
        if ($code instanceof InvalidValue) {
            return new ShownCountries([]);
        }
        $country = $code === null ? null : $this->countries->of($code);
        $wanted = match (true) {
            $code === null => $this->countries->all(),
            $country === null => [],
            default => [$country],
        };

        $exploration = $this->explored->by($filter, $code);
        $regions = $this->regions->counts();
        $towns = array_map(array_sum(...), $this->towns->counts());
        $shown = [];
        foreach ($wanted as $country) {
            $code = $country->code->asString();
            $numbers = self::count($country, $exploration, $regions[$code] ?? null, $towns[$code] ?? null);
            if ($numbers->presence->visited || $query->all || $query->code !== null) {
                $shown[] = $numbers;
            }
        }
        // by name already, and the sort keeps that order between equals
        usort($shown, static fn (CountryNumbers $a, CountryNumbers $b): int => [
            $b->presence->visited, $b->presence->days,
        ] <=> [$a->presence->visited, $a->presence->days]);

        return new ShownCountries($shown);
    }

    private static function count(
        Country $country,
        Exploration $exploration,
        ?int $regions,
        ?int $towns,
    ): CountryNumbers {
        $presence = $exploration->country($country->code);

        return new CountryNumbers(
            $country,
            $presence,
            $regions,
            // the owner's word about a country with one region is about that region
            $regions === 1 ? (int) $presence->visited : $exploration->visitedRegions($country->code),
            $towns,
            array_sum($exploration->visitedTowns($country->code)),
        );
    }
}
