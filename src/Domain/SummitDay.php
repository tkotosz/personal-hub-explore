<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A day a peak or pass was reached, with the activities and photos that did. */
final readonly class SummitDay
{
    public function __construct(
        public Peak $peak,
        public DayThere $day,
        /** The first time on that day. */
        public DateTimeImmutable $reachedAt,
    ) {
    }
}
