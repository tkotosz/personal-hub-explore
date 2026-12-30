<?php

declare(strict_types=1);

namespace App\Application\SaveSpot\Data;

use App\Application\ShownSpot;

final readonly class SavedSpot
{
    /** @param list<ShownSpot> $similar those it may be, the nearest first; only when nothing was saved */
    public function __construct(public Outcome $outcome, public ?ShownSpot $spot, public array $similar = [])
    {
    }
}
