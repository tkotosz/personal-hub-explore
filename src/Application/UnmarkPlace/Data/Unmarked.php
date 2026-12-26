<?php

declare(strict_types=1);

namespace App\Application\UnmarkPlace\Data;

use App\Domain\CountryCode;

final readonly class Unmarked
{
    /** @param CountryCode $country the one the place is, or is in */
    public function __construct(public CountryCode $country)
    {
    }
}
