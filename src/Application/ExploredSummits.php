<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\ExploredSummit;
use App\Domain\Filter;
use App\Domain\IgnoredPhotos;
use App\Domain\Visits;

/** The summits the owner was on, by their activities and photos. */
final readonly class ExploredSummits
{
    public function __construct(private Visits $visits, private IgnoredPhotos $ignored)
    {
    }

    /** @return list<ExploredSummit> the one that was new most recently first, those not reached at the end */
    public function all(): array
    {
        return $this->by(Filter::everything());
    }

    /** @return list<ExploredSummit> the same by the days that a filter lets through */
    public function by(Filter $filter): array
    {
        return ExploredSummit::all($this->visits->summitDays($filter), $this->ignored->summits());
    }
}
