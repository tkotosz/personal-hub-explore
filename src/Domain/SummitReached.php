<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A summit an activity reached. */
final readonly class SummitReached
{
    public function __construct(
        /** The activity's id. */
        public string $activity,
        public Peak $peak,
        public DateTimeImmutable $at,
        /** How close it came. */
        public float $meters,
        /** No activity reached it before. */
        public bool $isFirst,
    ) {
    }
}
