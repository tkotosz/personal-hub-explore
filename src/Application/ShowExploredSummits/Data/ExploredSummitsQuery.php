<?php

declare(strict_types=1);

namespace App\Application\ShowExploredSummits\Data;

final readonly class ExploredSummitsQuery
{
    /** @param ?string $id only this one; none when nothing ever reached it */
    public function __construct(public ?string $id = null)
    {
    }
}
