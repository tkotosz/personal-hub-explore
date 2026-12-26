<?php

declare(strict_types=1);

namespace App\Domain;

/** How far the towns of every country in the settings are read. */
final readonly class TownReadings
{
    public function __construct(
        private TownCountries $countries,
        private Regions $regions,
        private Towns $towns,
    ) {
    }

    /** @return list<TownReading> the countries whose regions were read, in the order of the settings */
    public function all(): array
    {
        $regionsReadAt = $readings = [];
        foreach ($this->regions->readings() as $reading) {
            $regionsReadAt[$reading->country->asString()] = $reading->readAt;
        }
        foreach ($this->towns->readings() as $reading) {
            $readings[$reading->country->asString()] = $reading;
        }
        $all = [];
        foreach ($this->countries->all as $country) {
            $code = $country->asString();
            if (isset($regionsReadAt[$code])) {
                $all[] = ($readings[$code] ?? new TownReading($country))->afterRegionsOf($regionsReadAt[$code]);
            }
        }

        return $all;
    }
}
