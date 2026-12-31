<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** An activity or a photo that was looked up: what it was in, never where exactly. */
final readonly class Seen
{
    /**
     * @param list<Visit> $visits none: at sea, or without a position
     * @param list<TownVisit> $towns
     * @param list<SummitVisit> $summits
     */
    public function __construct(
        public Source $source,
        public string $id,
        public string $fingerprint,
        public ?string $sport,
        public DateTimeImmutable $at,
        public Day $day,
        public array $visits,
        public array $towns = [],
        public array $summits = [],
    ) {
    }
}
