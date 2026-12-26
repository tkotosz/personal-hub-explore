<?php

declare(strict_types=1);

namespace App\Application\DrawBorders\Component;

use App\Application\DrawBorders\Data\BordersToDraw;
use App\Application\DrawBorders\Data\DrawnBorders;
use App\Domain\Countries;
use App\Domain\CountryCode;
use App\Domain\Regions;

final readonly class ReadBorders
{
    public function __construct(private Countries $countries, private Regions $regions)
    {
    }

    public function __invoke(BordersToDraw $query): DrawnBorders
    {
        $code = CountryCode::from($query->country);
        $country = $code instanceof CountryCode ? $this->countries->of($code) : null;

        return new DrawnBorders(match (true) {
            $country === null => [],
            $query->regions => $this->regions->shapes($country->code),
            default => [$country->code->asString() => $country->outline->encoded()],
        });
    }
}
