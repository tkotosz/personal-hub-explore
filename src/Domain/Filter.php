<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** What counts: a source, sports, a period, or only what the owner's site may show. Without any of them, everything. */
final readonly class Filter
{
    /** @param list<string> $sports */
    private function __construct(
        public ?Source $source,
        public array $sports,
        public ?Day $from,
        public ?Day $to,
        /** Set for the owner's site only: nothing that was not over by then. */
        public ?DateTimeImmutable $siteUntil = null,
    ) {
    }

    public static function everything(): self
    {
        return new self(null, [], null, null);
    }

    public static function only(Source $source): self
    {
        return new self($source, [], null, null);
    }

    /**
     * What the owner's site may show: no activity that is kept off it, no photo taken during one, and nothing that was
     * not over by then. A photo is over with the activity it was taken during.
     */
    public static function forSite(DateTimeImmutable $until): self
    {
        return new self(null, [], null, null, $until);
    }

    /**
     * @param list<string> $sports
     * @param ?string $from the first day, such as 2026-05-01
     * @param ?string $to the last day
     */
    public static function from(?Source $source, array $sports, ?string $from, ?string $to): self|InvalidValue
    {
        $first = $from === null ? null : Day::from($from);
        if ($first instanceof InvalidValue) {
            return new InvalidValue('from', $first->code, $first->message);
        }
        $last = $to === null ? null : Day::from($to);
        if ($last instanceof InvalidValue) {
            return new InvalidValue('to', $last->code, $last->message);
        }

        return new self($source, $sports, $first, $last);
    }

    /** A photo has no sport, so a picked sport leaves the photos out. */
    public function takes(Source $source): bool
    {
        return ($this->source === null || $this->source === $source)
            && ($source === Source::Activity || $this->sports === []);
    }

    /**
     * Whether the owner's word that they were somewhere counts. It has no source and no sport, and in a period
     * it counts only with a year that lies wholly in it.
     */
    public function takesMark(Mark $mark): bool
    {
        if ($this->source !== null || $this->sports !== []) {
            return false;
        }
        if ($this->from === null && $this->to === null) {
            return true;
        }

        return $mark->year !== null
            && ($this->from === null || !$mark->year->firstDay()->isBefore($this->from))
            && ($this->to === null || !$this->to->isBefore($mark->year->lastDay()));
    }
}
