<?php

declare(strict_types=1);

namespace App\Application\SetSpotRoute\Data;

/** One of the four, and only one. */
final readonly class RouteToSet
{
    /**
     * @param ?list<string> $lines as `EncodedLine` writes them
     * @param ?list<string> $mapIds routes in the map, in the order they are gone
     * @param ?list<array{float, float}> $stops latitudes and longitudes of places it goes through, in order
     */
    public function __construct(
        public string $id,
        public ?array $lines = null,
        /** The web address of a GPX file. */
        public ?string $gpxUrl = null,
        public ?array $mapIds = null,
        public ?array $stops = null,
    ) {
    }
}
