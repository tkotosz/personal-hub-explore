<?php

declare(strict_types=1);

namespace App\Application\IgnoreSummitPhotos\Data;

final readonly class PhotosOnSummit
{
    public function __construct(
        /** Its id in the map. */
        public string $summit,
        /** False: they count again. */
        public bool $ignore,
    ) {
    }
}
