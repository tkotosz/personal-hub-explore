<?php

declare(strict_types=1);

namespace App\Application\ReadTowns\Data;

final readonly class TownsRead
{
    public function __construct(
        /** The code of the country that was due; null when none was. */
        public ?string $country = null,
        public int $towns = 0,
        /** Why they could not be read. */
        public ?string $problem = null,
    ) {
    }
}
