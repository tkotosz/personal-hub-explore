<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** An activity or a photo as its source gives it: when it was, and where. */
final readonly class Trace
{
    private const string VIRTUAL = 'virtual_';

    /**
     * @param list<list<array{float, float}>> $lines latitudes and longitudes, in degrees: a route's, a new line
     *     after each pause, or the photo's one point
     */
    public function __construct(
        public Source $source,
        public string $id,
        public DateTimeImmutable $at,
        /** The activity's type; null for a photo. */
        public ?string $sport,
        public array $lines,
    ) {
    }

    /** Ridden indoors on the roads of a game: its places were not visited. */
    public function isVirtual(): bool
    {
        return $this->sport !== null && str_starts_with($this->sport, self::VIRTUAL);
    }

    /** @return list<array{float, float}> */
    public function points(): array
    {
        return array_merge(...$this->lines);
    }

    /** Another one when anything of it changed, or the borders it was looked up in. */
    public function fingerprint(string $borders): string
    {
        $lines = array_map(static fn (array $line): string => implode(' ', array_map(
            static fn (array $point): string => $point[0] . ',' . $point[1],
            $line,
        )), $this->lines);

        return hash('xxh128', implode('|', [$borders, $this->at->format('U'), $this->sport ?? '', ...$lines]));
    }
}
