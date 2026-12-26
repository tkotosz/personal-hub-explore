<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The regions of the countries that matter, kept with their borders. */
interface Regions
{
    /**
     * Asks for the regions of these countries: they are read soon. A country asked for already stays as it is.
     *
     * @param list<CountryCode> $countries
     */
    public function want(array $countries): void;

    /** @return list<RegionReading> every country asked for, the one asked for first at the front */
    public function readings(): array;

    /**
     * Puts the regions of a country in place of the ones it had.
     *
     * @param list<RegionBorder> $regions
     */
    public function keep(CountryCode $country, array $regions, DateTimeImmutable $readAt): void;

    /** What is kept of the country stays. */
    public function failed(CountryCode $country, DateTimeImmutable $at): void;

    /** Another one whenever a border changed: what was found with another version is out of date. */
    public function version(): string;

    /** @return list<Region> by name; none until they were read */
    public function in(CountryCode $country): array;

    public function of(PlaceId $id): ?Region;

    /** @return array<string, int> how many regions each country has, by its code; only those that were read */
    public function counts(): array;

    /** @return list<RegionBorder> */
    public function borders(CountryCode $country): array;

    /** @return array<string, list<string>> the borders of a country's regions to draw them (`Outline::encoded()`), by id */
    public function shapesIn(CountryCode $country): array;

    /**
     * The same of some regions of any country; one that is not known is left out.
     *
     * @param list<PlaceId> $ids
     * @return array<string, list<string>> by id
     */
    public function shapes(array $ids): array;
}
