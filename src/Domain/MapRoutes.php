<?php

declare(strict_types=1);

namespace App\Domain;

/** The marked bike and hiking routes in the map. */
interface MapRoutes
{
    /**
     * Those with the words in their name or their short name that go through the area.
     *
     * @return list<RouteOnMap> by name
     * @throws SourceUnavailable
     */
    public function find(string $words, Area $area): array;

    /**
     * The lines of some routes, one after the other. What does not exist gives none.
     *
     * @param non-empty-list<MapId> $ids in the order they are gone
     * @return list<list<array{float, float}>> latitudes and longitudes, in degrees
     * @throws SourceUnavailable
     */
    public function lines(array $ids): array;
}
