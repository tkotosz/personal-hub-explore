<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\ExploredSummit;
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
        return ExploredSummit::all($this->visits->summitDays(), $this->ignored->summits());
    }
}
