<?php

declare(strict_types=1);

namespace App\Application\RemoveSpot\Data;

final readonly class SpotToRemove
{
    public function __construct(public string $id)
    {
    }
}
