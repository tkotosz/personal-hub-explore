<?php

declare(strict_types=1);

namespace App\Domain;

/** A place someone was in: a region, or only the country while its regions are not known. */
final readonly class Visit
{
    public function __construct(public CountryCode $country, public ?RegionId $region)
    {
    }
}
