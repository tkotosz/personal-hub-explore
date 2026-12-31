<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A town an activity reached. */
final readonly class TownReached
{
    public function __construct(
        public PlaceId $town,
        public DateTimeImmutable $at,
        /** No activity reached it before. */
        public bool $isFirst,
    ) {
    }
}
