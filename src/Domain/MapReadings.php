<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** How far the towns and the peaks of the countries in the settings are read. */
final readonly class MapReadings
{
    public function __construct(
        private PickedCountries $countries,
        private Regions $regions,
        private Towns $towns,
        private Peaks $peaks,
    ) {
    }

    /** @return list<MapReading> the countries whose regions were read, in the order of the settings */
    public function towns(): array
    {
        return $this->afterRegions($this->countries->towns, $this->towns->readings());
    }

    /** @return list<MapReading> as the towns */
    public function peaks(): array
    {
        return $this->afterRegions($this->countries->peaks, $this->peaks->readings());
    }

    /**
     * Whether something is read in the next minutes, regions too: worth waiting for, as everything is looked up again
     * after it.
     */
    public function isMoreComingAt(DateTimeImmutable $now): bool
    {
        return array_any(
            $this->regions->readings(),
            static fn (RegionReading $reading): bool => $reading->isComingAt($now),
        ) || array_any(
            [...$this->towns(), ...$this->peaks()],
            static fn (MapReading $reading): bool => $reading->isComingAt($now),
        );
    }

    /**
     * Whether a country of the settings that was asked for is still without its towns or its peaks: what was found
     * until then lacks them, though nothing changed since.
     */
    public function isIncomplete(): bool
    {
        $asked = array_map(
            static fn (RegionReading $reading): CountryCode => $reading->country,
            $this->regions->readings(),
        );

        return self::anyMissing($asked, $this->countries->towns, $this->towns->readings())
            || self::anyMissing($asked, $this->countries->peaks, $this->peaks->readings());
    }

    /** How many of the countries in the settings could not be read the last time: towns and peaks each count. */
    public function failing(): int
    {
        return count(array_filter(
            [...$this->towns(), ...$this->peaks()],
            static fn (MapReading $reading): bool => $reading->failedAt !== null,
        ));
    }

    /**
     * @param list<CountryCode> $asked
     * @param list<CountryCode> $countries
     * @param list<MapReading> $kept
     */
    private static function anyMissing(array $asked, array $countries, array $kept): bool
    {
        $read = array_filter($kept, static fn (MapReading $reading): bool => $reading->readAt !== null);
        $has = array_map(static fn (MapReading $reading): string => $reading->country->asString(), $read);
        $wanted = array_map(static fn (CountryCode $country): string => $country->asString(), $countries);

        return array_any(
            $asked,
            static fn (CountryCode $country): bool => in_array($country->asString(), $wanted, true)
                && !in_array($country->asString(), $has, true),
        );
    }

    /**
     * @param list<CountryCode> $countries
     * @param list<MapReading> $kept
     * @return list<MapReading>
     */
    private function afterRegions(array $countries, array $kept): array
    {
        $regionsReadAt = $readings = $all = [];
        foreach ($this->regions->readings() as $reading) {
            $regionsReadAt[$reading->country->asString()] = $reading->readAt;
        }
        foreach ($kept as $reading) {
            $readings[$reading->country->asString()] = $reading;
        }
        foreach ($countries as $country) {
            $code = $country->asString();
            if (isset($regionsReadAt[$code])) {
                $all[] = ($readings[$code] ?? new MapReading($country))->afterRegionsOf($regionsReadAt[$code]);
            }
        }

        return $all;
    }
}
