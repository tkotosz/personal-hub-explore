<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\CountryCode;
use App\Domain\SourceUnavailable;
use App\Domain\TownOnMap;
use App\Domain\TownSource;

/** The towns on the map a test draws. */
final class InMemoryTownSource implements TownSource
{
    /** @var array<string, list<TownOnMap>> by country */
    public array $towns = [];

    public bool $answers = true;

    /** @var list<string> the countries asked for */
    public array $asked = [];

    public function townsOf(CountryCode $country): iterable
    {
        $this->asked[] = $country->asString();
        yield from $this->towns[$country->asString()] ?? [];
        if (!$this->answers) {
            throw new SourceUnavailable('The map does not answer.');
        }
    }
}
