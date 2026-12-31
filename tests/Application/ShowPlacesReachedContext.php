<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowPlacesReached\Data\PlacesReachedQuery;
use App\Application\ShowPlacesReached\Data\ShownPlacesReached;
use App\Application\ShowPlacesReached\ShowPlacesReached;
use App\Domain\Area;
use App\Domain\CountryCode;
use App\Domain\SummitReached;
use App\Domain\TownBorder;
use App\Domain\Towns;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Psr\Clock\ClockInterface;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowPlacesReached use case (features/show_places_reached.feature). */
final class ShowPlacesReachedContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LastResult $last,
        private readonly Towns $towns,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Given('the map has no :town any more')]
    public function theMapHasNoMore(string $town): void
    {
        $gone = InventedWorld::idOf($town);
        $this->towns->keep(CountryCode::fromTrusted('XW'), array_filter(
            $this->towns->near(new Area(-90.0, 90.0, -180.0, 180.0)),
            static fn (TownBorder $border): bool => $border->town->id->asString() !== $gone,
        ), $this->clock->now());
    }

    #[When('what the activities reached is asked for')]
    public function allIsAskedFor(): void
    {
        $this->last->value = $this->pipelines->run(ShowPlacesReached::class, new PlacesReachedQuery());
    }

    #[When('what :id reached is asked for')]
    public function oneIsAskedFor(string $id): void
    {
        $this->last->value = $this->pipelines->run(ShowPlacesReached::class, new PlacesReachedQuery([$id]));
    }

    #[Then(':id reached :towns')]
    public function reached(string $id, string $towns): void
    {
        $shown = $this->shown()->activities[$id]->towns ?? null;
        Assert::notNull($shown);
        $names = array_map(
            static fn (array $one): string => $one[1]->name . ($one[0]->isFirst ? ' (new)' : ''),
            $shown,
        );
        Assert::same(implode(', ', $names), $towns);
    }

    #[Then(':id came to the summits :summits')]
    public function cameToTheSummits(string $id, string $summits): void
    {
        $shown = $this->shown()->activities[$id]->summits ?? null;
        Assert::notNull($shown);
        $names = array_map(
            static fn (SummitReached $one): string => $one->peak->name . ($one->isFirst ? ' (new)' : ''),
            $shown,
        );
        Assert::same(implode(', ', $names), $summits);
    }

    #[Then(':id was not looked up yet')]
    public function wasNotLookedUp(string $id): void
    {
        Assert::keyNotExists($this->shown()->activities, $id);
    }

    #[Then('only :id is answered')]
    public function onlyIsAnswered(string $id): void
    {
        Assert::same(array_keys($this->shown()->activities), [$id]);
    }

    #[Then('the answer is current')]
    public function theAnswerIsCurrent(): void
    {
        Assert::true($this->shown()->isCurrent);
    }

    #[Then('the answer is not current')]
    public function theAnswerIsNotCurrent(): void
    {
        Assert::false($this->shown()->isCurrent);
    }

    private function shown(): ShownPlacesReached
    {
        Assert::isInstanceOf($this->last->value, ShownPlacesReached::class);

        return $this->last->value;
    }
}
