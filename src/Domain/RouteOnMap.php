<?php

declare(strict_types=1);

namespace App\Domain;

/** A marked bike or hiking route the map knows. A long one is there in several parts. */
final readonly class RouteOnMap
{
    public function __construct(
        public MapId $id,
        public string $name,
        /** The short name on its signs. */
        public ?string $ref,
        /** What it is for, in the map's own words. */
        public string $type,
        public ?string $from,
        public ?string $to,
        public Area $area,
    ) {
    }
}
