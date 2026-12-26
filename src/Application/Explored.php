<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\CountryCode;
use App\Domain\Exploration;
use App\Domain\Filter;
use App\Domain\Marks;
use App\Domain\Towns;
use App\Domain\Visits;

/** Where the owner was: the days that a filter lets through, and their marks. */
final readonly class Explored
{
    public function __construct(private Visits $visits, private Towns $towns, private Marks $marks)
    {
    }

    /** @param ?CountryCode $country only the days in it, when nothing is asked about the others */
    public function by(Filter $filter, ?CountryCode $country = null): Exploration
    {
        return new Exploration(
            $this->visits->days($filter, $country),
            $this->visits->towns($filter, $country),
            $this->marks->all(),
            $this->towns->cities(),
            $filter,
        );
    }
}
