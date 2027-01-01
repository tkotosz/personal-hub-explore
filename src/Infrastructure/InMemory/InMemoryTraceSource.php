<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\RecordingUnavailable;
use App\Domain\Source;
use App\Domain\SourceUnavailable;
use App\Domain\Trace;
use App\Domain\TraceSource;
use Closure;

/** The activities and photos a test makes up. */
final class InMemoryTraceSource implements TraceSource
{
    /** @var array<string, Trace> by id */
    public array $traces = [];

    public string $photosVersion = '1';

    public bool $answers = true;
    /** @var list<string> the activities whose files were not read yet */
    public array $unread = [];
    /** @var list<string> the activities whose recordings cannot be read */
    public array $broken = [];
    /** @var ?Closure(string): void what happens while a recording or a photo is read, given its id */
    public ?Closure $meanwhile = null;
    /** How often a recording was asked for. */
    public int $recordings = 0;

    /** How often all of a source was read. */
    public int $read = 0;

    public function all(Source $source): iterable
    {
        ++$this->read;
        foreach ($this->traces as $trace) {
            if ($trace->source === $source) {
                if ($source === Source::Photo && $this->meanwhile !== null) {
                    ($this->meanwhile)($trace->id);
                }
                yield $source === Source::Activity ? $trace->withLines([]) : $trace;
            }
        }
        if (!$this->answers) {
            throw new SourceUnavailable('The source does not answer.');
        }
    }

    public function linesOf(string $activity): ?array
    {
        ++$this->recordings;
        if ($this->meanwhile !== null) {
            ($this->meanwhile)($activity);
        }
        if (in_array($activity, $this->broken, true)) {
            throw new RecordingUnavailable($activity);
        }

        return in_array($activity, $this->unread, true) ? null : $this->traces[$activity]->lines ?? null;
    }

    public function photosVersion(): string
    {
        return $this->photosVersion;
    }
}
