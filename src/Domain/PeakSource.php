<?php

declare(strict_types=1);

namespace App\Domain;

/** The map the peaks come from (OpenStreetMap). */
interface PeakSource
{
    /**
     * @return list<Peak> every named peak and pass of a country, at least one
     * @throws SourceUnavailable also when it is not the whole list
     */
    public function peaksOf(CountryCode $country): array;
}
