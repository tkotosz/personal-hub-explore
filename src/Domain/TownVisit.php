<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A town someone was in the border of. */
final readonly class TownVisit
{
    public function __construct(
        public Place $place,
        /** When they first went inside its border. */
        public DateTimeImmutable $enteredAt,
        /** When they first came near its center; null: they only passed through. */
        public ?DateTimeImmutable $reachedAt,
    ) {
    }

    public function isReached(): bool
    {
        return $this->reachedAt !== null;
    }
}
