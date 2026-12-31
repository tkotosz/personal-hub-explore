<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\CountryCode;
use App\Domain\Peak;
use App\Domain\PeakSource;
use App\Domain\SourceUnavailable;

/** The peaks on the map a test draws. */
final class InMemoryPeakSource implements PeakSource
{
    /** @var array<string, list<Peak>> by country */
    public array $peaks = [];

    public bool $answers = true;

    /** @var list<string> the countries asked for */
    public array $asked = [];

    public function peaksOf(CountryCode $country): array
    {
        $this->asked[] = $country->asString();

        return $this->answers
            ? $this->peaks[$country->asString()] ?? []
            : throw new SourceUnavailable('The map does not answer.');
    }
}
