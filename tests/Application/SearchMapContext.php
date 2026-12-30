<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SearchMap\Data\MapQuery;
use App\Application\SearchMap\Data\PlaceFound;
use App\Application\SearchMap\Data\PlacesFound;
use App\Application\SearchMap\SearchMap;
use App\Domain\CountryCode;
use App\Domain\FoundOnMap;
use App\Domain\MapId;
use App\Domain\MapIsSilent;
use App\Domain\Position;
use App\Infrastructure\InMemory\InMemoryMapSearch;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the SearchMap use case (features/search_map.feature). */
final class SearchMapContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryMapSearch $map,
        private readonly LastResult $last,
    ) {
    }

    #[Given('the map knows :name, :mapId, in :place')]
    public function theMapKnows(string $name, string $mapId, string $place): void
    {
        $this->map->places[] = new FoundOnMap(
            MapId::fromTrusted($mapId),
            $name,
            "$name, $place",
            'waterfall',
            Position::fromTrusted(...InventedWorld::place($place)),
            CountryCode::fromTrusted($place === 'Easttown' ? 'XE' : 'XW'),
        );
    }

    #[Given('the map does not answer a search')]
    public function theMapDoesNotAnswer(): void
    {
        $this->map->answers = false;
    }

    #[When('the owner looks up :words')]
    public function theOwnerLooksUp(string $words): void
    {
        $this->last->value = $this->pipelines->run(SearchMap::class, new MapQuery($words));
    }

    #[When('the owner looks up :words in the country :code')]
    public function theOwnerLooksUpInACountry(string $words, string $code): void
    {
        $this->last->value = $this->pipelines->run(SearchMap::class, new MapQuery($words, $code));
    }

    #[Then('the map gives :ids')]
    public function theMapGives(string $ids): void
    {
        Assert::same(implode(', ', array_keys($this->found())), $ids);
    }

    #[Then('none of them is a spot')]
    public function noneIsASpot(): void
    {
        foreach ($this->found() as $place) {
            Assert::null($place->savedAs);
        }
    }

    #[Then(':mapId is the spot :name')]
    public function isTheSpot(string $mapId, string $name): void
    {
        Assert::same($this->place($mapId)->savedAs?->spot->name->asString(), $name);
    }

    #[Then(':mapId is no spot')]
    public function isNoSpot(string $mapId): void
    {
        Assert::null($this->place($mapId)->savedAs);
    }

    #[Then('the map is silent')]
    public function theMapIsSilent(): void
    {
        Assert::isInstanceOf($this->last->value, MapIsSilent::class);
    }

    private function place(string $mapId): PlaceFound
    {
        return $this->found()[$mapId] ?? throw new LogicException("The map did not give $mapId");
    }

    /** @return array<string, PlaceFound> by their ids in the map */
    private function found(): array
    {
        $found = $this->last->value;
        Assert::isInstanceOf($found, PlacesFound::class);
        $places = [];
        foreach ($found->places as $place) {
            $places[$place->place->id->asString()] = $place;
        }

        return $places;
    }
}
