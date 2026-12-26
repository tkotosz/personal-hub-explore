<?php

declare(strict_types=1);

namespace App\Domain;

/** A town someone was in the border of. */
final readonly class TownVisit
{
    public function __construct(
        public Place $place,
        /** Near its center too. */
        public bool $reached,
    ) {
    }
}
