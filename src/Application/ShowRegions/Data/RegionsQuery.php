<?php

declare(strict_types=1);

namespace App\Application\ShowRegions\Data;

use App\Application\FilterInput;

/** The regions of a country, or one region. */
final readonly class RegionsQuery
{
    private function __construct(
        public FilterInput $filter,
        public ?string $country,
        public ?string $region,
    ) {
    }

    public static function ofCountry(string $code, FilterInput $filter): self
    {
        return new self($filter, $code, null);
    }

    public static function region(string $id, FilterInput $filter): self
    {
        return new self($filter, null, $id);
    }
}
