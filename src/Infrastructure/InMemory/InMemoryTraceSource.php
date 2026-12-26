<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Source;
use App\Domain\SourceUnavailable;
use App\Domain\Trace;
use App\Domain\TraceSource;

/** The activities and photos a test makes up. */
final class InMemoryTraceSource implements TraceSource
{
    /** @var array<string, Trace> by id */
    public array $traces = [];

    public string $photosVersion = '1';

    public bool $answers = true;

    /** How often all of a source was read. */
    public int $read = 0;

    public function all(Source $source): iterable
    {
        ++$this->read;
        foreach ($this->traces as $trace) {
            if ($trace->source === $source) {
                yield $trace;
            }
        }
        if (!$this->answers) {
            throw new SourceUnavailable('The source does not answer.');
        }
    }

    public function photosVersion(): string
    {
        return $this->photosVersion;
    }
}
