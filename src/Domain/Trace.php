<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** An activity or a photo as its source gives it: when it was, and where. */
final readonly class Trace
{
    private const string VIRTUAL = 'virtual_';

    /**
     * @param list<list<array{0: float, 1: float, 2: int, 3?: ?float}>> $lines latitudes and longitudes in
     *     degrees, when, in seconds, and how high, in meters, when that is known: what an activity recorded, a new line
     *     after each pause, or the photo's one point
     */
    public function __construct(
        public Source $source,
        public string $id,
        public DateTimeImmutable $at,
        /** The activity's type; null for a photo. */
        public ?string $sport,
        public array $lines,
        /** Another one when what an activity recorded may have changed; empty for a photo. */
        public string $revision = '',
        /** When the activity was over, with its pauses; null while that is not known, and for a photo. */
        public ?DateTimeImmutable $endedAt = null,
        /** The owner keeps the activity off the map of their site. */
        public bool $isOffSite = false,
    ) {
    }

    /** @param list<list<array{0: float, 1: float, 2: int, 3?: ?float}>> $lines */
    public function withLines(array $lines): self
    {
        return new self(
            $this->source,
            $this->id,
            $this->at,
            $this->sport,
            $lines,
            $this->revision,
            $this->endedAt,
            $this->isOffSite,
        );
    }

    public function offSite(): self
    {
        return new self(
            $this->source,
            $this->id,
            $this->at,
            $this->sport,
            $this->lines,
            $this->revision,
            $this->endedAt,
            true,
        );
    }

    /** On the roads of a game: its places were not visited. The service `activities` goes by the same prefix. */
    public function isVirtual(): bool
    {
        return $this->sport !== null && str_starts_with($this->sport, self::VIRTUAL);
    }

    /**
     * Another one when anything of it changed, or the borders it was looked up in. Not when it is kept off the site:
     * nothing has to be looked up again for that.
     */
    public function fingerprint(string $borders): string
    {
        $lines = array_map(static fn (array $line): string => implode(' ', array_map(
            static fn (array $point): string => $point[0] . ',' . $point[1],
            $line,
        )), $this->lines);

        $parts = [$borders, $this->at->format('U'), $this->sport ?? '', ...$lines];

        return hash('xxh128', implode('|', $this->revision === '' ? $parts : [...$parts, $this->revision]));
    }
}
