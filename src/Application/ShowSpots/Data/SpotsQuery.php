<?php

declare(strict_types=1);

namespace App\Application\ShowSpots\Data;

use App\Domain\SpotKind;

/** Null: it does not matter. */
final readonly class SpotsQuery
{
    public function __construct(
        /** The id of the only one wanted. */
        public ?string $id = null,
        public ?bool $been = null,
        public ?string $country = null,
        public ?SpotKind $kind = null,
        /** Words in the name, the note or the title of a reference. */
        public ?string $text = null,
        public ?bool $isStarred = null,
    ) {
    }
}
