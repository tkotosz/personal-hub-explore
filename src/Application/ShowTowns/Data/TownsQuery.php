<?php

declare(strict_types=1);

namespace App\Application\ShowTowns\Data;

use App\Application\FilterInput;

/** Every town of a region by name, one town, or without either every town the owner visited or passed. */
final readonly class TownsQuery
{
    private function __construct(
        public FilterInput $filter,
        public ?string $region,
        public ?string $town,
    ) {
    }

    public static function ofRegion(string $id, FilterInput $filter): self
    {
        return new self($filter, $id, null);
    }

    public static function town(string $id, FilterInput $filter): self
    {
        return new self($filter, null, $id);
    }

    public static function seen(FilterInput $filter): self
    {
        return new self($filter, null, null);
    }
}
