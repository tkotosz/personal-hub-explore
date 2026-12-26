<?php

declare(strict_types=1);

namespace App\Application\ShowCountries\Data;

use App\Application\CountryNumbers;

final readonly class ShownCountries
{
    /** @param list<CountryNumbers> $countries */
    public function __construct(public array $countries)
    {
    }
}
