<?php

declare(strict_types=1);

namespace App\Application\SaveSpot\Data;

enum Outcome
{
    case Created;
    /** The spot was there already and got something new. */
    case Added;
    /** The spot was there already with all of it. */
    case Unchanged;
    /** Nothing was saved: it may be one that is there. */
    case Similar;
}
