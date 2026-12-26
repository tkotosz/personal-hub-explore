<?php

declare(strict_types=1);

namespace App\Application\ShowDays\Data;

use App\Application\FilterInput;

/** The days in a region or in a town: a city can be both, with one id. */
final readonly class DaysQuery
{
    private function __construct(
        public ?string $region,
        public ?string $town,
        public FilterInput $filter,
        public int $first,
        public int $offset,
    ) {
    }

    public static function inRegion(string $id, FilterInput $filter, int $first, int $offset): self
    {
        return new self($id, null, $filter, $first, $offset);
    }

    public static function inTown(string $id, FilterInput $filter, int $first, int $offset): self
    {
        return new self(null, $id, $filter, $first, $offset);
    }
}
