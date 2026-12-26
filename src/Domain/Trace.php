<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** An activity or a photo as its source gives it: when it was, and where. */
final readonly class Trace
{
    private const string VIRTUAL = 'virtual_';

    /** @param list<array{float, float}> $points latitudes and longitudes, in degrees: a route's, or the photo's one */
    public function __construct(
        public Source $source,
        public string $id,
        public DateTimeImmutable $at,
        /** The activity's type; null for a photo. */
        public ?string $sport,
        public array $points,
    ) {
    }

    /** Ridden indoors on the roads of a game: its places were not visited. */
    public function isVirtual(): bool
    {
        return $this->sport !== null && str_starts_with($this->sport, self::VIRTUAL);
    }

    /** Another one when anything of it changed, or the borders it was looked up in. */
    public function fingerprint(string $borders): string
    {
        $points = array_map(static fn (array $point): string => $point[0] . ',' . $point[1], $this->points);

        return hash('xxh128', implode('|', [$borders, $this->at->format('U'), $this->sport ?? '', ...$points]));
    }
}
