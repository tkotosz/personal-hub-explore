<?php

declare(strict_types=1);

namespace App\Application\ReadPeaks\Data;

final readonly class PeaksRead
{
    public function __construct(
        /** The code of the country that was due; null when none was. */
        public ?string $country = null,
        public int $peaks = 0,
        /** Why they could not be read. */
        public ?string $problem = null,
    ) {
    }
}
