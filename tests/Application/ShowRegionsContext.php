<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FilterInput;
use App\Application\RegionNumbers;
use App\Application\ShowRegions\Data\RegionsQuery;
use App\Application\ShowRegions\Data\ShownRegions;
use App\Application\ShowRegions\ShowRegions;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowRegions use case (features/show_regions.feature). */
final class ShowRegionsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner looks at the regions of :country')]
    public function theOwnerLooks(string $country): void
    {
        $this->look(RegionsQuery::ofCountry(InventedWorld::idOf($country), new FilterInput()));
    }

    #[When('the owner looks at the regions of :country by :source')]
    public function theOwnerLooksBySource(string $country, string $source): void
    {
        $this->look(RegionsQuery::ofCountry(InventedWorld::idOf($country), ExploreContext::filterBy($source)));
    }

    #[When('the owner looks at the region :region')]
    public function theOwnerLooksAtOne(string $region): void
    {
        $this->look(RegionsQuery::region(InventedWorld::idOf($region), new FilterInput()));
    }

    #[Then('the regions are:')]
    public function theRegionsAre(TableNode $table): void
    {
        Assert::isInstanceOf($this->last->value, ShownRegions::class);
        Assert::same(array_map(static fn (RegionNumbers $shown): array => [
            'region' => $shown->region->name,
            'visited' => $shown->presence->visited ? 'yes' : 'no',
            'days' => (string) $shown->presence->days,
            'activities' => (string) $shown->presence->activities,
            'photos' => (string) $shown->presence->photos,
        ], $this->last->value->regions), $table->getHash());
    }

    private function look(RegionsQuery $query): void
    {
        $this->last->value = $this->pipelines->run(ShowRegions::class, $query);
    }
}
