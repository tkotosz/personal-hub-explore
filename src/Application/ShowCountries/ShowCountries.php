<?php

declare(strict_types=1);

namespace App\Application\ShowCountries;

use App\Application\ShowCountries\Component\CountThem;
use App\Application\ShowCountries\Data\CountriesQuery;
use App\Application\ShowCountries\Data\ShownCountries;
use App\Domain\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the countries the owner was in, with how much, or one country. */
final readonly class ShowCountries
{
    /** @return Pipeline<CountriesQuery, ShownCountries, InvalidValue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CountriesQuery::class, 'Show countries')
            ->pipe(CountThem::class);
    }
}
