<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Country;
use App\Domain\CountryCode;
use App\Domain\Outline;
use App\Domain\RegionBorder;
use App\Domain\RegionSource;
use App\Domain\SourceUnavailable;

/** The map a test draws. */
final class InMemoryRegionSource implements RegionSource
{
    /** @var array<string, list<RegionBorder>> by country */
    public array $regions = [];

    /** @var array<string, Outline> the whole border of a country, by its code */
    public array $countries = [];

    public bool $answers = true;

    /** @var list<string> the countries asked for */
    public array $asked = [];

    public function regionsOf(CountryCode $country): array
    {
        $this->asked[] = $country->asString();

        return $this->answers
            ? $this->regions[$country->asString()] ?? []
            : throw new SourceUnavailable('The map does not answer.');
    }

    public function borderOf(Country $country): Outline
    {
        return $this->countries[$country->code->asString()] ?? $country->outline;
    }
}
