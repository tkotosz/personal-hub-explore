<?php

declare(strict_types=1);

namespace App\Application\MarkPlace\Data;

final readonly class PlaceToMark
{
    public function __construct(
        /** A country's code, or the id of a region or a town. */
        public string $place,
        public bool $been,
        public ?int $year = null,
    ) {
    }
}
