<?php

declare(strict_types=1);

namespace App\Domain;

/** What the activities and the photos are looked up in: the borders of the regions and of the towns, and the peaks. */
final readonly class Borders
{
    public function __construct(private Regions $regions, private Towns $towns, private Peaks $peaks)
    {
    }

    /** Another one when any border or peak changed: what was found in others is out of date. */
    public function version(): string
    {
        return trim("{$this->regions->version()} {$this->towns->version()} {$this->peaks->version()}");
    }
}
