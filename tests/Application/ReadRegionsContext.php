<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\CountryCode;
use App\Domain\Region;
use App\Domain\Regions;
use App\Infrastructure\InMemory\InMemoryRegionSource;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** The steps of the ReadRegions use case (features/read_regions.feature). */
final class ReadRegionsContext implements Context
{
    public function __construct(private readonly Regions $regions, private readonly InMemoryRegionSource $map)
    {
    }

    #[Then(':country has the regions :regions')]
    public function hasTheRegions(string $country, string $regions): void
    {
        Assert::same(implode(', ', $this->namesIn($country)), $regions);
    }

    #[Then(':country has no regions')]
    public function hasNoRegions(string $country): void
    {
        Assert::same($this->namesIn($country), []);
    }

    #[Then('the map was asked again')]
    public function theMapWasAskedAgain(): void
    {
        Assert::count($this->map->asked, 1);
    }

    #[Then('the map was not asked again')]
    public function theMapWasNotAskedAgain(): void
    {
        Assert::count($this->map->asked, 0);
    }

    /** @return list<string> */
    private function namesIn(string $country): array
    {
        return array_map(
            static fn (Region $region): string => $region->name,
            $this->regions->in(CountryCode::fromTrusted(InventedWorld::idOf($country))),
        );
    }
}
