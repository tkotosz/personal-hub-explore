<?php

declare(strict_types=1);

namespace App\Application\ShowSummitsStatus\Component;

use App\Application\ShowSummitsStatus\Data\SummitsStatus;
use App\Application\ShowSummitsStatus\Data\SummitsStatusQuery;
use App\Domain\Filter;
use App\Domain\Peaks;
use App\Domain\Source;
use App\Domain\Visits;

final readonly class ReadSummitsStatus
{
    public function __construct(private Peaks $peaks, private Visits $visits)
    {
    }

    public function __invoke(SummitsStatusQuery $query): SummitsStatus
    {
        $countries = $isKnown = [];
        foreach ($this->peaks->readings() as $reading) {
            if ($reading->readAt !== null) {
                $countries[] = [$reading->country, $this->peaks->countOf($reading->country), $reading->readAt];
                $isKnown[$reading->country->asString()] = true;
            }
        }
        $there = $elsewhere = [];
        foreach ($this->visits->days(Filter::only(Source::Activity)) as $day) {
            foreach ($day->activities as $activity) {
                if (isset($isKnown[$day->country->asString()])) {
                    $there[$activity] = true;
                } else {
                    $elsewhere[$activity] = $day->day->asString();
                }
            }
        }
        $without = array_diff_key($elsewhere, $there);
        krsort($without);
        arsort($without);

        return new SummitsStatus($countries, array_map(strval(...), array_keys($without)));
    }
}
