<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CountryNumbers;
use App\Application\FilterInput;
use App\Application\RegionNumbers;
use App\Application\ShowCountries\Data\CountriesQuery;
use App\Application\ShowCountries\Data\ShownCountries;
use App\Application\ShowCountries\ShowCountries;
use App\Application\ShowRegions\Data\RegionsQuery;
use App\Application\ShowRegions\Data\ShownRegions;
use App\Application\ShowRegions\ShowRegions;
use App\Application\ShowTowns\Data\ShownTowns;
use App\Application\ShowTowns\Data\TownsQuery;
use App\Application\ShowTowns\ShowTowns;
use App\Application\TownNumbers;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowTowns use case (features/show_towns.feature). */
final class ShowTownsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner looks at the towns of :region')]
    public function theOwnerLooks(string $region): void
    {
        $this->look(TownsQuery::ofRegion(InventedWorld::idOf($region), new FilterInput()));
    }

    #[When('the owner looks at the town :town')]
    public function theOwnerLooksAtOne(string $town): void
    {
        $this->look(TownsQuery::town(InventedWorld::idOf($town), new FilterInput()));
    }

    #[When('the owner looks at a town that does not exist')]
    public function theOwnerLooksAtNone(): void
    {
        $this->look(TownsQuery::town('relation/404', new FilterInput()));
    }

    #[When('the owner looks at all towns')]
    public function theOwnerLooksAtAll(): void
    {
        $this->look(TownsQuery::seen(new FilterInput()));
    }

    #[When('the owner looks at all towns by :source')]
    public function theOwnerLooksAtAllBySource(string $source): void
    {
        $this->look(TownsQuery::seen(ExploreContext::filterBy($source)));
    }

    #[Then('the towns are:')]
    public function theTownsAre(TableNode $table): void
    {
        Assert::same(array_map(static fn (TownNumbers $shown): array => [
            'town' => $shown->town->name,
            'state' => match (true) {
                $shown->presence->visited => 'visited',
                $shown->presence->isPassed() => 'passed',
                default => '',
            },
            'days' => (string) $shown->presence->days,
            'activities' => (string) $shown->presence->activities,
            'photos' => (string) $shown->presence->photos,
            'first day' => $shown->presence->firstDay?->asString() ?? '',
        ], $this->shown()), $table->getHash());
    }

    #[Then('there are no towns')]
    public function thereAreNone(): void
    {
        Assert::same($this->shown(), []);
    }

    #[Then('/^(\d+) towns? of "(.+)" (?:is|are) visited, of (\d+)$/')]
    public function townsAreVisited(int $visited, string $place, int $all): void
    {
        $numbers = $this->numbersOf($place);
        Assert::same([$numbers->visitedTowns, $numbers->towns], [$visited, $all]);
    }

    #[Then('nothing is known of the towns of :country')]
    public function nothingIsKnownOf(string $country): void
    {
        Assert::null($this->numbersOf($country)->towns);
    }

    private function numbersOf(string $place): CountryNumbers|RegionNumbers
    {
        $id = InventedWorld::idOf($place);
        if (strlen($id) === 2) {
            $shown = $this->pipelines->run(ShowCountries::class, new CountriesQuery(new FilterInput(), code: $id));
            Assert::isInstanceOf($shown, ShownCountries::class);

            return $shown->countries[0];
        }
        $shown = $this->pipelines->run(ShowRegions::class, RegionsQuery::region($id, new FilterInput()));
        Assert::isInstanceOf($shown, ShownRegions::class);

        return $shown->regions[0];
    }

    /** @return list<TownNumbers> */
    private function shown(): array
    {
        Assert::isInstanceOf($this->last->value, ShownTowns::class);

        return $this->last->value->towns;
    }

    private function look(TownsQuery $query): void
    {
        $this->last->value = $this->pipelines->run(ShowTowns::class, $query);
    }
}
