<?php

declare(strict_types=1);

namespace App\Application\MarkPlace\Data;

final readonly class PlaceToMark
{
    public function __construct(
        /** A country's code or a region's id. */
        public string $place,
        public bool $been,
        public ?int $year = null,
    ) {
    }
}
