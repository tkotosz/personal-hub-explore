<?php

declare(strict_types=1);

namespace App\Application\RemoveSpot\Data;

use App\Domain\Uuid;

final readonly class RemovedSpot
{
    public function __construct(public Uuid $id)
    {
    }
}
