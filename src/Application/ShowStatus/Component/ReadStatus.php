<?php

declare(strict_types=1);

namespace App\Application\ShowStatus\Component;

use App\Application\ShowStatus\Data\Status;
use App\Application\ShowStatus\Data\StatusQuery;
use App\Domain\Countries;
use App\Domain\Regions;
use App\Domain\Source;
use App\Domain\SourceReadings;
use App\Domain\TownReadings;
use App\Domain\Visits;

final readonly class ReadStatus
{
    public function __construct(
        private Countries $countries,
        private Regions $regions,
        private TownReadings $towns,
        private SourceReadings $readings,
        private Visits $visits,
    ) {
    }

    public function __invoke(StatusQuery $query): Status
    {
        $activities = $this->readings->of(Source::Activity);
        $photos = $this->readings->of(Source::Photo);
        $waiting = $waitingForTowns = [];
        $failed = null;
        foreach ($this->regions->readings() as $reading) {
            $country = $reading->readAt === null ? $this->countries->of($reading->country) : null;
            if ($country !== null) {
                $waiting[] = $country;
                $failed ??= $reading->failedAt === null ? null : "The regions of $country->name could not be read.";
            }
        }
        foreach ($this->towns->all() as $reading) {
            $country = $reading->readAt === null ? $this->countries->of($reading->country) : null;
            if ($country !== null) {
                $waitingForTowns[] = $country;
                $failed ??= $reading->failedAt === null ? null : "The towns of $country->name could not be read.";
            }
        }

        return new Status(
            $activities,
            $photos,
            $waiting,
            $waitingForTowns,
            $activities->problem ?? $photos->problem ?? $failed,
            $this->visits->firstDay(),
            $this->visits->sports(),
        );
    }
}
