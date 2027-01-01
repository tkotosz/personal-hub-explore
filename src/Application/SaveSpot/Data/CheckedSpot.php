<?php

declare(strict_types=1);

namespace App\Application\SaveSpot\Data;

use App\Domain\CountryCode;
use App\Domain\MapId;
use App\Domain\Position;
use App\Domain\Spot;
use App\Domain\SpotKind;
use App\Domain\SpotName;
use App\Domain\SpotNote;
use App\Domain\WebAddress;

final readonly class CheckedSpot
{
    /** @param list<array{WebAddress, ?string}> $references each address once, with its title */
    public function __construct(
        public SpotName $name,
        public SpotKind $kind,
        public Position $position,
        public ?MapId $mapId,
        public ?CountryCode $country,
        public ?SpotNote $note,
        public array $references,
        public ?Spot $addTo,
        public bool $isAnother,
        public bool $isStarred,
    ) {
    }
}
