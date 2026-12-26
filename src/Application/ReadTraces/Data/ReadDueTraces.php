<?php

declare(strict_types=1);

namespace App\Application\ReadTraces\Data;

use App\Domain\Source;

final readonly class ReadDueTraces
{
    public function __construct(public Source $source)
    {
    }
}
