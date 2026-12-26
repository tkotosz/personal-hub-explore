<?php

declare(strict_types=1);

namespace App\Infrastructure\OpenStreetMap;

/** A named border on the map. */
final readonly class MapBorder
{
    public function __construct(
        /** The map's own id of it, e.g. `relation/123`. */
        public string $id,
        public string $name,
        /** Its code in ISO 3166-2, such as FR-01, where the map has one. */
        public ?string $code,
        public BorderLines $lines,
        /** @var ?array{float, float} the point the map names as its middle: latitude and longitude, in degrees */
        public ?array $center = null,
    ) {
    }
}
