<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CountryNumbers;
use App\Application\FilterInput;
use App\Application\ShowCountries\Data\CountriesQuery;
use App\Application\ShowCountries\Data\ShownCountries;
use App\Application\ShowCountries\ShowCountries;
use App\Domain\InvalidValue;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowCountries use case (features/show_countries.feature). */
final class ShowCountriesContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner looks at the countries')]
    public function theOwnerLooks(): void
    {
        $this->look(new CountriesQuery(new FilterInput()));
    }

    #[When('the owner looks at the countries by :source')]
    public function theOwnerLooksBySource(string $source): void
    {
        $this->look(new CountriesQuery(ExploreContext::filterBy($source)));
    }

    #[When('the owner looks at the countries by the sport :sport')]
    public function theOwnerLooksBySport(string $sport): void
    {
        $this->look(new CountriesQuery(new FilterInput(sports: [$sport])));
    }

    #[When('the owner looks at all countries by the sport :sport')]
    public function theOwnerLooksAtAll(string $sport): void
    {
        $this->look(new CountriesQuery(new FilterInput(sports: [$sport]), all: true));
    }

    #[When('the owner looks at the countries from :from to :to')]
    public function theOwnerLooksAtAPeriod(string $from, string $to): void
    {
        $this->look(new CountriesQuery(new FilterInput(from: $from, to: $to)));
    }

    #[Then('the countries are:')]
    public function theCountriesAre(TableNode $table): void
    {
        Assert::same(array_map(static fn (CountryNumbers $shown): array => [
            'country' => $shown->country->name,
            'days' => (string) $shown->presence->days,
            'activities' => (string) $shown->presence->activities,
            'photos' => (string) $shown->presence->photos,
            'regions' => "$shown->visitedRegions of $shown->regions",
            'first day' => $shown->presence->firstDay?->asString() ?? '',
            'last day' => $shown->presence->lastDay?->asString() ?? '',
        ], $this->shown()), $table->getHash());
    }

    #[Then(':count countries are shown')]
    public function countriesAreShown(int $count): void
    {
        Assert::count($this->shown(), $count);
    }

    #[Then('the filter is refused for its :field')]
    public function theFilterIsRefused(string $field): void
    {
        $refused = $this->last->value;
        Assert::isInstanceOf($refused, InvalidValue::class);
        Assert::same($refused->field, $field);
    }

    /** @return list<CountryNumbers> */
    private function shown(): array
    {
        Assert::isInstanceOf($this->last->value, ShownCountries::class);

        return $this->last->value->countries;
    }

    private function look(CountriesQuery $query): void
    {
        $this->last->value = $this->pipelines->run(ShowCountries::class, $query);
    }
}
