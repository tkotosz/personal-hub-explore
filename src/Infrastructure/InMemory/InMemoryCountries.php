<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Countries;
use App\Domain\Country;
use App\Domain\CountryCode;

/** The countries a test draws. */
final class InMemoryCountries implements Countries
{
    /** @var array<string, Country> */
    private array $countries = [];

    public function add(Country $country): void
    {
        $this->countries[$country->code->asString()] = $country;
        uasort($this->countries, static fn (Country $a, Country $b): int => $a->name <=> $b->name);
    }

    public function all(): array
    {
        return array_values($this->countries);
    }

    public function of(CountryCode $code): ?Country
    {
        return $this->countries[$code->asString()] ?? null;
    }
}
