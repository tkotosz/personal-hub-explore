<?php

declare(strict_types=1);

namespace App\Domain;

/** The borders the activities and the photos are looked up in: those of the regions and of the towns. */
final readonly class Borders
{
    public function __construct(private Regions $regions, private Towns $towns)
    {
    }

    /** Another one when any border changed: what was found in others is out of date. */
    public function version(): string
    {
        return trim($this->regions->version() . ' ' . $this->towns->version());
    }
}
