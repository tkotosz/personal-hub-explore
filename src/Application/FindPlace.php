<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Countries;
use App\Domain\CountryCode;
use App\Domain\NoSuchPlace;
use App\Domain\Place;
use App\Domain\PlaceId;
use App\Domain\Regions;
use App\Domain\Towns;

/**
 * The country, the region or the town an id is of. A country without regions is found as the country, and a city
 * that is a region too as the region.
 */
final readonly class FindPlace
{
    public function __construct(private Countries $countries, private Regions $regions, private Towns $towns)
    {
    }

    public function by(string $id): Place|NoSuchPlace
    {
        $code = CountryCode::from($id);
        if ($code instanceof CountryCode) {
            return $this->countries->of($code) === null ? new NoSuchPlace() : new Place($code);
        }
        $id = PlaceId::from($id);
        if (!$id instanceof PlaceId) {
            return new NoSuchPlace();
        }
        $region = $this->regions->of($id);
        if ($region !== null) {
            return new Place($region->country, $region->id);
        }

        return array_first($this->towns->of([$id]))?->place() ?? new NoSuchPlace();
    }
}
