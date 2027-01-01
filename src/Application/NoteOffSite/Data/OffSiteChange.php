<?php

declare(strict_types=1);

namespace App\Application\NoteOffSite\Data;

/** The owner kept an activity off the map of their site, or put it back. */
final readonly class OffSiteChange
{
    public function __construct(public string $activity, public bool $isOffSite)
    {
    }
}
