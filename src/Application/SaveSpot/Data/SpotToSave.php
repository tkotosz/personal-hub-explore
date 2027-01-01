<?php

declare(strict_types=1);

namespace App\Application\SaveSpot\Data;

use App\Domain\SpotKind;

final readonly class SpotToSave
{
    /** @param list<ReferenceToSave> $references */
    public function __construct(
        public string $name,
        public SpotKind $kind,
        public float $latitude,
        public float $longitude,
        public ?string $mapId = null,
        /** Null: worked out from the position. */
        public ?string $country = null,
        public ?string $note = null,
        public array $references = [],
        /** The id of the spot it is, when that is known. */
        public ?string $addTo = null,
        /** It is none of those with a name like it. */
        public bool $isAnother = false,
        /** True stars it. False changes nothing on a spot that is there already. */
        public bool $isStarred = false,
    ) {
    }
}
