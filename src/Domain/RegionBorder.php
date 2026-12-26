<?php

declare(strict_types=1);

namespace App\Domain;

/** A region and its border, exact enough to say what lies in it. */
final readonly class RegionBorder
{
    public function __construct(public Region $region, public Outline $outline)
    {
    }
}
