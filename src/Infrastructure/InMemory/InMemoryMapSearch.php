<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\CountryCode;
use App\Domain\FoundOnMap;
use App\Domain\MapSearch;
use App\Domain\SourceUnavailable;

/** A map a test makes up. */
final class InMemoryMapSearch implements MapSearch
{
    /** @var list<FoundOnMap> */
    public array $places = [];

    public bool $answers = true;

    public function find(string $words, ?CountryCode $country): array
    {
        if (!$this->answers) {
            throw new SourceUnavailable('The map does not answer.');
        }

        return array_values(array_filter(
            $this->places,
            static fn (FoundOnMap $place): bool => str_contains(strtolower($place->fullName), strtolower($words))
                && ($country === null || ($place->country?->equals($country) ?? false)),
        ));
    }
}
