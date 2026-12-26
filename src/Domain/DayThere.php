<?php

declare(strict_types=1);

namespace App\Domain;

/** A day in a region, with what was done there. */
final readonly class DayThere
{
    /**
     * @param list<string> $activities ids, the first one first
     * @param list<string> $photos ids, the first one taken first
     */
    public function __construct(public Day $day, public array $activities, public array $photos)
    {
    }
}
