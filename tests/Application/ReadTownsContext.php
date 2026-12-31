<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ReadTowns\Data\ReadDueTowns;
use App\Application\ReadTowns\Data\TownsRead;
use App\Application\ReadTowns\ReadTowns;
use App\Domain\PlaceId;
use App\Domain\Town;
use App\Domain\Towns;
use App\Infrastructure\InMemory\InMemoryTownSource;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ReadTowns use case (features/read_towns.feature). */
final class ReadTownsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Towns $towns,
        private readonly InMemoryTownSource $map,
    ) {
    }

    #[When('the hub reads the next towns')]
    public function theHubReadsTheNextTowns(): void
    {
        $this->map->asked = [];
        Assert::isInstanceOf($this->pipelines->run(ReadTowns::class, new ReadDueTowns()), TownsRead::class);
    }

    #[When('the map answers for towns again')]
    public function theMapAnswersAgain(): void
    {
        $this->map->answers = true;
    }

    #[Given('the map stops answering for towns')]
    public function theMapStopsAnswering(): void
    {
        $this->map->answers = false;
    }

    #[Then(':region has the towns :towns')]
    public function hasTheTowns(string $region, string $towns): void
    {
        $names = array_map(
            static fn (Town $town): string => $town->name,
            $this->towns->in(PlaceId::fromTrusted(InventedWorld::idOf($region))),
        );
        Assert::same(implode(', ', $names), $towns);
    }

    #[Then('the map was not asked for towns')]
    public function theMapWasNotAsked(): void
    {
        Assert::same($this->map->asked, []);
    }

    #[Then('the map was asked for the towns of :country')]
    public function theMapWasAsked(string $country): void
    {
        Assert::same($this->map->asked, [InventedWorld::idOf($country)]);
    }
}
