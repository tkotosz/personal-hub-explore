<?php

declare(strict_types=1);

namespace App\Application\ShowPlacesReached\Component;

use App\Application\ShowPlacesReached\Data\ActivityPlaces;
use App\Application\ShowPlacesReached\Data\PlacesReachedQuery;
use App\Application\ShowPlacesReached\Data\ShownPlacesReached;
use App\Domain\Borders;
use App\Domain\MapReadings;
use App\Domain\Source;
use App\Domain\SourceReadings;
use App\Domain\Towns;
use App\Domain\Visits;

/** A town the map has no more is left out: its activities are about to be looked up again. */
final readonly class ReadPlacesReached
{
    public function __construct(
        private Visits $visits,
        private Towns $towns,
        private SourceReadings $readings,
        private Borders $borders,
        private MapReadings $mapReadings,
    ) {
    }

    public function __invoke(PlacesReachedQuery $query): ShownPlacesReached
    {
        $activities = $this->visits->reached($query->activities);
        $ids = $towns = [];
        foreach (array_merge(...array_values($activities)) as $reached) {
            $ids[$reached->town->asString()] = $reached->town;
        }
        foreach ($this->towns->of(array_values($ids)) as $town) {
            $towns[$town->id->asString()] = $town;
        }
        $summits = $this->visits->summitsReached($query->activities);
        $shown = [];
        foreach ($activities as $activity => $all) {
            $named = [];
            foreach ($all as $reached) {
                $town = $towns[$reached->town->asString()] ?? null;
                if ($town !== null) {
                    $named[] = [$reached, $town];
                }
            }
            $shown[$activity] = new ActivityPlaces($named, $summits[$activity] ?? []);
        }

        return new ShownPlacesReached(
            $this->readings->of(Source::Activity)->isIn($this->borders->version())
                && !$this->mapReadings->isIncomplete(),
            $shown,
        );
    }
}
