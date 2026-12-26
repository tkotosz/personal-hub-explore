<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Country;
use App\Domain\Presence;
use App\Domain\Town;

/** A town and how much the owner was there. */
final readonly class TownNumbers
{
    public function __construct(
        public Town $town,
        public Country $country,
        public Presence $presence,
    ) {
    }
}
