<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The peaks and passes of the countries in the settings. */
interface Peaks
{
    /** @return list<MapReading> every country that was tried */
    public function readings(): array;

    /**
     * What the map has of a country now. One on a border belongs to both countries, and is gone only when none has it
     * any more. A gone one is not forgotten: the visits to it stay.
     *
     * @param list<Peak> $peaks
     */
    public function keep(CountryCode $country, array $peaks, DateTimeImmutable $readAt): void;

    /** What is kept of the country stays. */
    public function failed(CountryCode $country, DateTimeImmutable $at): void;

    /** Another one whenever a peak changed: what was found with another version is out of date. */
    public function version(): string;

    /** How many the map had of the country the last time. */
    public function countOf(CountryCode $country): int;

    /** @return list<Peak> every peak and pass of a country, by id */
    public function in(CountryCode $country): array;

    /** @return list<Peak> without the gone ones */
    public function near(Area $area): array;

    /** @return list<MapId> those the map has no more */
    public function gone(): array;
}
