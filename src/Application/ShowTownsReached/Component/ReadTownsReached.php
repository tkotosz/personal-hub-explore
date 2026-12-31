<?php

declare(strict_types=1);

namespace App\Application\ShowTownsReached\Component;

use App\Application\ShowTownsReached\Data\ShownTownsReached;
use App\Application\ShowTownsReached\Data\TownsReachedQuery;
use App\Domain\Borders;
use App\Domain\Source;
use App\Domain\SourceReadings;
use App\Domain\Towns;
use App\Domain\Visits;

/** A town the map has no more is left out: its activities are about to be looked up again. */
final readonly class ReadTownsReached
{
    public function __construct(
        private Visits $visits,
        private Towns $towns,
        private SourceReadings $readings,
        private Borders $borders,
    ) {
    }

    public function __invoke(TownsReachedQuery $query): ShownTownsReached
    {
        $activities = $this->visits->reached($query->activities);
        $ids = $towns = [];
        foreach (array_merge(...array_values($activities)) as $reached) {
            $ids[$reached->town->asString()] = $reached->town;
        }
        foreach ($this->towns->of(array_values($ids)) as $town) {
            $towns[$town->id->asString()] = $town;
        }
        $shown = [];
        foreach ($activities as $activity => $all) {
            $shown[$activity] = [];
            foreach ($all as $reached) {
                $town = $towns[$reached->town->asString()] ?? null;
                if ($town !== null) {
                    $shown[$activity][] = [$reached, $town];
                }
            }
        }

        return new ShownTownsReached(
            $this->readings->of(Source::Activity)->isIn($this->borders->version()),
            $shown,
        );
    }
}
