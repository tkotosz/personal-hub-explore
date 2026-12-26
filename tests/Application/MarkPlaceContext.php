<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CountryNumbers;
use App\Application\FilterInput;
use App\Application\MarkPlace\Data\PlaceToMark;
use App\Application\MarkPlace\MarkPlace;
use App\Application\ShowCountries\Data\CountriesQuery;
use App\Application\ShowCountries\Data\ShownCountries;
use App\Application\ShowCountries\ShowCountries;
use App\Application\UnmarkPlace\Data\PlaceToUnmark;
use App\Application\UnmarkPlace\Data\Unmarked;
use App\Application\UnmarkPlace\UnmarkPlace;
use App\Domain\InvalidValue;
use App\Domain\Regions;
use App\Infrastructure\InMemory\InMemoryRegions;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the MarkPlace and UnmarkPlace use cases (features/mark_place.feature). */
final class MarkPlaceContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Regions $regions,
        private readonly LastResult $last,
    ) {
    }

    #[Given('the regions are not known')]
    public function theRegionsAreNotKnown(): void
    {
        Assert::isInstanceOf($this->regions, InMemoryRegions::class);
        $this->regions->clear();
    }

    #[When('the owner says that they were in :place in :year')]
    public function theOwnerSaysAYear(string $place, int $year): void
    {
        $command = new PlaceToMark(InventedWorld::idOf($place), true, $year);
        $this->last->value = $this->pipelines->run(MarkPlace::class, $command);
    }

    #[When('the owner says that they were in a place that does not exist')]
    public function theOwnerWasNowhere(): void
    {
        $this->last->value = $this->pipelines->run(MarkPlace::class, new PlaceToMark('relation/404', true));
    }

    #[When('the owner takes back what they said about :place')]
    public function theOwnerTakesItBack(string $place): void
    {
        $unmarked = $this->pipelines->run(UnmarkPlace::class, new PlaceToUnmark(InventedWorld::idOf($place)));
        Assert::isInstanceOf($unmarked, Unmarked::class);
    }

    #[Then('the year is refused')]
    public function theYearIsRefused(): void
    {
        $refused = $this->last->value;
        Assert::isInstanceOf($refused, InvalidValue::class);
        Assert::same($refused->field, 'year');
    }

    #[Then('the visited countries are :countries')]
    public function theVisitedCountriesAre(string $countries): void
    {
        Assert::same(implode(', ', array_keys($this->visited())), $countries);
    }

    #[Then('no country is visited')]
    public function noCountryIsVisited(): void
    {
        Assert::same($this->visited(), []);
    }

    #[Then(':count region(s) of :country is/are visited')]
    public function regionsAreVisited(int $count, string $country): void
    {
        Assert::same($this->numbersOf($country)->visitedRegions, $count);
    }

    #[Then(':country has :count day(s)')]
    public function hasDays(string $country, int $count): void
    {
        Assert::same($this->numbersOf($country)->presence->days, $count);
    }

    private function numbersOf(string $country): CountryNumbers
    {
        return $this->visited()[$country] ?? throw new LogicException("$country is not visited");
    }

    /** @return array<string, CountryNumbers> by name */
    private function visited(): array
    {
        $shown = $this->pipelines->run(ShowCountries::class, new CountriesQuery(new FilterInput()));
        Assert::isInstanceOf($shown, ShownCountries::class);
        $visited = [];
        foreach ($shown->countries as $numbers) {
            $visited[$numbers->country->name] = $numbers;
        }

        return $visited;
    }
}
