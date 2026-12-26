<?php

declare(strict_types=1);

namespace App\Application\ShowDays\Data;

use App\Application\FilterInput;

final readonly class DaysQuery
{
    public function __construct(
        public string $region,
        public FilterInput $filter,
        public int $first,
        public int $offset,
    ) {
    }
}
