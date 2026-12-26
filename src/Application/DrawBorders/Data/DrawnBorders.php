<?php

declare(strict_types=1);

namespace App\Application\DrawBorders\Data;

final readonly class DrawnBorders
{
    /** @param array<string, list<string>> $shapes rings as encoded lines, by the country's code or the region's id */
    public function __construct(public array $shapes)
    {
    }
}
