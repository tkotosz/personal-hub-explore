<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Countries;
use App\Domain\CountryCode;
use App\Domain\NoSuchPlace;
use App\Domain\Region;
use App\Domain\RegionId;
use App\Domain\Regions;

/** The country or the region an id is of. A country without regions is found as the country. */
final readonly class FindPlace
{
    public function __construct(private Countries $countries, private Regions $regions)
    {
    }

    public function by(string $id): CountryCode|Region|NoSuchPlace
    {
        $code = CountryCode::from($id);
        if ($code instanceof CountryCode) {
            return $this->countries->of($code) === null ? new NoSuchPlace() : $code;
        }
        $region = RegionId::from($id);

        return ($region instanceof RegionId ? $this->regions->of($region) : null) ?? new NoSuchPlace();
    }
}
