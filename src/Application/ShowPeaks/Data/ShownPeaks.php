<?php

declare(strict_types=1);

namespace App\Application\ShowPeaks\Data;

use App\Domain\Peak;

final readonly class ShownPeaks
{
    /** @param list<array{Peak, bool}> $peaks each with whether an activity reached it */
    public function __construct(public array $peaks)
    {
    }
}
