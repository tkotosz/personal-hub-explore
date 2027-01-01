<?php

declare(strict_types=1);

namespace App\Application\ChangeSpot\Data;

use App\Domain\SpotKind;

/** What is null stays as it is. */
final readonly class SpotChange
{
    /** @param list<string> $removeReferences their ids */
    public function __construct(
        public string $id,
        public ?string $name = null,
        public ?SpotKind $kind = null,
        public ?float $latitude = null,
        public ?float $longitude = null,
        /** An empty text takes the note away. */
        public ?string $note = null,
        public ?bool $been = null,
        public ?bool $isStarred = null,
        public array $removeReferences = [],
    ) {
    }
}
