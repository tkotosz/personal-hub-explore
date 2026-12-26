<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\CountryCode;
use App\Domain\PlaceId;
use App\Domain\Region;
use App\Domain\RegionBorder;
use App\Domain\RegionReading;
use App\Domain\Regions;
use DateTimeImmutable;

/** The regions in memory: for the tests. */
final class InMemoryRegions implements Regions
{
    /** @var array<string, RegionReading> by country */
    private array $readings = [];

    /** @var array<string, list<RegionBorder>> by country */
    private array $borders = [];

    public function clear(): void
    {
        $this->readings = $this->borders = [];
    }

    public function want(array $countries): void
    {
        foreach ($countries as $country) {
            $this->readings[$country->asString()] ??= new RegionReading($country);
        }
    }

    public function readings(): array
    {
        return array_values($this->readings);
    }

    public function keep(CountryCode $country, array $regions, DateTimeImmutable $readAt): void
    {
        usort($regions, static fn (RegionBorder $a, RegionBorder $b): int => $a->region->name <=> $b->region->name);
        $this->readings[$country->asString()] = new RegionReading($country, $readAt);
        $this->borders[$country->asString()] = $regions;
    }

    public function failed(CountryCode $country, DateTimeImmutable $at): void
    {
        $readAt = ($this->readings[$country->asString()] ?? null)?->readAt;
        $this->readings[$country->asString()] = new RegionReading($country, $readAt, $at);
    }

    public function version(): string
    {
        return $this->borders === [] ? '' : hash('xxh128', serialize($this->borders));
    }

    public function in(CountryCode $country): array
    {
        return array_map(static fn (RegionBorder $border): Region => $border->region, $this->borders($country));
    }

    public function of(PlaceId $id): ?Region
    {
        return array_find(
            array_merge(...array_map($this->in(...), array_column($this->readings, 'country'))),
            static fn (Region $region): bool => $region->id->equals($id),
        );
    }

    public function counts(): array
    {
        return array_map(count(...), $this->borders);
    }

    public function borders(CountryCode $country): array
    {
        return $this->borders[$country->asString()] ?? [];
    }

    public function shapesIn(CountryCode $country): array
    {
        return self::encoded($this->borders($country));
    }

    public function shapes(array $ids): array
    {
        $wanted = array_map(static fn (PlaceId $id): string => $id->asString(), $ids);

        return self::encoded(array_filter(
            array_merge(...array_values($this->borders)),
            static fn (RegionBorder $border): bool => in_array($border->region->id->asString(), $wanted, true),
        ));
    }

    /**
     * @param array<RegionBorder> $borders
     * @return array<string, list<string>>
     */
    private static function encoded(array $borders): array
    {
        $shapes = [];
        foreach ($borders as $border) {
            $shapes[$border->region->id->asString()] = $border->outline->encoded();
        }

        return $shapes;
    }
}
