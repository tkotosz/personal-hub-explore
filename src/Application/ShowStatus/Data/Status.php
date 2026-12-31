<?php

declare(strict_types=1);

namespace App\Application\ShowStatus\Data;

use App\Domain\Country;
use App\Domain\Day;
use App\Domain\SourceReading;

final readonly class Status
{
    /**
     * @param list<Country> $waitingFor for their regions
     * @param list<Country> $waitingForTowns
     * @param list<Country> $waitingForSummits
     * @param array<string, int> $sports how many activities of each, the most frequent one first
     */
    public function __construct(
        public SourceReading $activities,
        public SourceReading $photos,
        public array $waitingFor,
        public array $waitingForTowns,
        public array $waitingForSummits,
        public ?string $problem,
        public ?Day $firstDay,
        public array $sports,
    ) {
    }
}
