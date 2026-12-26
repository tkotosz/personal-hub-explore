<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Source;
use App\Domain\SourceReading;
use App\Domain\SourceReadings;

/** How far each source is read, in memory: for the tests. */
final class InMemorySourceReadings implements SourceReadings
{
    /** @var array<string, SourceReading> */
    private array $readings = [];

    public function of(Source $source): SourceReading
    {
        return $this->readings[$source->value] ?? new SourceReading($source);
    }

    public function keep(SourceReading $reading): void
    {
        $this->readings[$reading->source->value] = $reading;
    }
}
