<?php

declare(strict_types=1);

namespace App\Application\NoteOffSite\Data;

final readonly class OffSiteNoted
{
    public function __construct(
        /** Whether the places on the site were made anew for it. */
        public bool $isRenewed,
    ) {
    }
}
