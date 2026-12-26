<?php

declare(strict_types=1);

namespace App\Application\ShowCountries\Component;

use App\Application\CountryNumbers;
use App\Application\ShowCountries\Data\CountriesQuery;
use App\Application\ShowCountries\Data\ShownCountries;
use App\Domain\Countries;
use App\Domain\Country;
use App\Domain\CountryCode;
use App\Domain\Exploration;
use App\Domain\InvalidValue;
use App\Domain\Marks;
use App\Domain\Regions;
use App\Domain\Visits;

/** The days that count and the owner's marks, put together country by country. */
final readonly class CountThem
{
    public function __construct(
        private Countries $countries,
        private Regions $regions,
        private Visits $visits,
        private Marks $marks,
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

        $exploration = new Exploration($this->visits->days($filter, $code), $this->marks->all(), $filter);
        $regions = $this->regions->counts();
        $shown = [];
        foreach ($wanted as $country) {
            $numbers = self::count($country, $exploration, $regions[$country->code->asString()] ?? null);
            if ($numbers->presence->visited || $query->all || $code !== null) {
                $shown[] = $numbers;
            }
        }
        // by name already, and the sort keeps that order between equals
        usort($shown, static fn (CountryNumbers $a, CountryNumbers $b): int => [
            $b->presence->visited, $b->presence->days,
        ] <=> [$a->presence->visited, $a->presence->days]);

        return new ShownCountries($shown);
    }

    private static function count(Country $country, Exploration $exploration, ?int $regions): CountryNumbers
    {
        $presence = $exploration->country($country->code);

        return new CountryNumbers(
            $country,
            $presence,
            $regions,
            // the owner's word about a country with one region is about that region
            $regions === 1 ? (int) $presence->visited : $exploration->visitedRegions($country->code),
        );
    }
}
