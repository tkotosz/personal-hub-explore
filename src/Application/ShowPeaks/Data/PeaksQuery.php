<?php

declare(strict_types=1);

namespace App\Application\ShowPeaks\Data;

final readonly class PeaksQuery
{
    /** @param string $country its code; one that is none has no peaks */
    public function __construct(public string $country)
    {
    }
}
