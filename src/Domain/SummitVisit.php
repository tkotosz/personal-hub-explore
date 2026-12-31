<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A peak or pass someone reached. */
final readonly class SummitVisit
{
    public function __construct(
        public Peak $peak,
        /** When they were closest to it. */
        public DateTimeImmutable $reachedAt,
        /** How close that was. */
        public float $meters,
    ) {
    }
}
