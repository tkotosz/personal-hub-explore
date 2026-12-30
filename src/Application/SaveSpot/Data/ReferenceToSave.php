<?php

declare(strict_types=1);

namespace App\Application\SaveSpot\Data;

final readonly class ReferenceToSave
{
    public function __construct(public string $url, public ?string $title = null)
    {
    }
}
