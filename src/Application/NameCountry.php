<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Countries;
use App\Domain\Spot;

/** A spot as it is shown. */
final readonly class NameCountry
{
    public function __construct(private Countries $countries)
    {
    }

    public function of(Spot $spot): ShownSpot
    {
        return new ShownSpot(
            $spot,
            $spot->country === null ? null : $this->countries->of($spot->country)?->name,
        );
    }
}
