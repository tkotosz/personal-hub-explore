<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The towns of the countries in the settings, kept with their borders. */
interface Towns
{
    /** @return list<TownReading> every country that was tried */
    public function readings(): array;

    /**
     * Puts the towns of a country in place of the ones it had. When they break off in the middle, nothing changes.
     *
     * @param iterable<TownBorder> $towns
     * @return int how many
     */
    public function keep(CountryCode $country, iterable $towns, DateTimeImmutable $readAt): int;

    /** What is kept of the country stays. */
    public function failed(CountryCode $country, DateTimeImmutable $at): void;

    /** Another one whenever a town changed: what was found with another version is out of date. */
    public function version(): string;

    /** @return array<string, array<string, int>> how many towns each region has, by country and region; only those read */
    public function counts(): array;

    /** @return list<Town> by name */
    public function in(PlaceId $region): array;

    /**
     * @param list<PlaceId> $ids
     * @return list<Town> by name; one that is not kept is left out
     */
    public function of(array $ids): array;

    /** @return array<string, true> the ids of the cities that are a region too */
    public function cities(): array;

    /** @return list<TownBorder> every one that may have something in the area */
    public function near(Area $area): array;

    /**
     * @param list<PlaceId> $ids
     * @return array<string, list<string>> their borders to draw them (`Outline::encoded()`), by id
     */
    public function shapes(array $ids): array;
}
