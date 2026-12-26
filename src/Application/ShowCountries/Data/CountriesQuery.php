<?php

declare(strict_types=1);

namespace App\Application\ShowCountries\Data;

use App\Application\FilterInput;

final readonly class CountriesQuery
{
    public function __construct(
        public FilterInput $filter,
        /** The countries the owner was never in too. */
        public bool $all = false,
        /** Only the country of this code, visited or not. */
        public ?string $code = null,
    ) {
    }
}
