<?php

declare(strict_types=1);

namespace App\Application\ReadRegions\Data;

final readonly class RegionsRead
{
    public function __construct(
        /** The code of the country that was due; null when none was. */
        public ?string $country = null,
        public int $regions = 0,
        /** Why they could not be read. */
        public ?string $problem = null,
    ) {
    }
}
