<?php

declare(strict_types=1);

namespace App\Application\NoteOffSite;

use App\Application\NoteOffSite\Component\NoteIt;
use App\Application\NoteOffSite\Data\OffSiteChange;
use App\Application\NoteOffSite\Data\OffSiteNoted;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an activity kept off the owner's site, or put back, and the places there made anew for it. */
final readonly class NoteOffSite
{
    /** @return Pipeline<OffSiteChange, OffSiteNoted, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(OffSiteChange::class, 'Note off site')
            ->pipe(NoteIt::class);
    }
}
