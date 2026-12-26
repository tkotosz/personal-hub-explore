<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Area;
use App\Domain\CountryCode;
use App\Domain\PlaceId;
use App\Domain\Town;
use App\Domain\TownBorder;
use App\Domain\TownReading;
use App\Domain\Towns;
use DateTimeImmutable;

/** The towns in memory: for the tests. */
final class InMemoryTowns implements Towns
{
    /** @var array<string, TownReading> by country */
    private array $readings = [];

    /** @var array<string, list<TownBorder>> by country */
    private array $borders = [];

    public function readings(): array
    {
        return array_values($this->readings);
    }

    public function keep(CountryCode $country, iterable $towns, DateTimeImmutable $readAt): int
    {
        $borders = [...$towns];
        usort($borders, static fn (TownBorder $a, TownBorder $b): int => $a->town->name <=> $b->town->name);
        $this->borders[$country->asString()] = $borders;
        $this->readings[$country->asString()] = new TownReading($country, $readAt);

        return count($borders);
    }

    public function failed(CountryCode $country, DateTimeImmutable $at): void
    {
        $readAt = ($this->readings[$country->asString()] ?? null)?->readAt;
        $this->readings[$country->asString()] = new TownReading($country, $readAt, $at);
    }

    public function version(): string
    {
        return $this->borders === [] ? '' : hash('xxh128', serialize($this->borders));
    }

    public function counts(): array
    {
        return array_map(static fn (array $borders): array => array_count_values(array_map(
            static fn (TownBorder $border): string => $border->town->region->id->asString(),
            $borders,
        )), $this->borders);
    }

    public function in(PlaceId $region): array
    {
        return $this->those(static fn (Town $town): bool => $town->region->id->equals($region));
    }

    public function of(array $ids): array
    {
        return $this->those(static fn (Town $town): bool => array_any($ids, $town->id->equals(...)));
    }

    public function cities(): array
    {
        $cities = $this->those(static fn (Town $town): bool => $town->id->equals($town->region->id));

        return array_fill_keys(array_map(static fn (Town $town): string => $town->id->asString(), $cities), true);
    }

    public function near(Area $area): array
    {
        return array_values(array_filter(
            array_merge(...array_values($this->borders)),
            static fn (TownBorder $border): bool => $border->outline->area()->overlaps($area),
        ));
    }

    public function shapes(array $ids): array
    {
        $shapes = [];
        foreach (array_merge(...array_values($this->borders)) as $border) {
            if (array_any($ids, $border->town->id->equals(...))) {
                $shapes[$border->town->id->asString()] = $border->outline->encoded();
            }
        }

        return $shapes;
    }

    /**
     * @param callable(Town): bool $wanted
     * @return list<Town>
     */
    private function those(callable $wanted): array
    {
        $all = array_map(
            static fn (TownBorder $border): Town => $border->town,
            array_merge(...array_values($this->borders)),
        );
        usort($all, static fn (Town $a, Town $b): int => $a->name <=> $b->name);

        return array_values(array_filter($all, $wanted));
    }
}
