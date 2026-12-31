<?php

declare(strict_types=1);

namespace App\Domain;

/** Where the activities and the photos come from: the platform's own services. */
interface TraceSource
{
    /**
     * Every activity, and every photo that has a position, in no particular order, read as it is used. An activity
     * comes without its lines, as they are large: `linesOf()` has them.
     *
     * @return iterable<Trace>
     * @throws SourceUnavailable also in the middle: what came before it is not all
     */
    public function all(Source $source): iterable;

    /**
     * What an activity recorded, as the lines of a `Trace`; none when it has no positions.
     *
     * @return ?list<list<array{0: float, 1: float, 2: int, 3?: ?float}>> null while its
     *     service has not read it yet: ask again later
     * @throws RecordingUnavailable only this one
     * @throws SourceUnavailable
     */
    public function linesOf(string $activity): ?array;

    /**
     * What the photos are as of now: another one after each import. While it stays the same there is nothing
     * new to read.
     *
     * @throws SourceUnavailable
     */
    public function photosVersion(): string;
}
