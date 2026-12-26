<?php

declare(strict_types=1);

namespace App\Domain;

/** What a route or a photo was in. */
final readonly class Found
{
    /**
     * @param list<Visit> $visits each place once
     * @param list<CountryCode> $missing the countries whose regions have to be read to say it exactly
     */
    public function __construct(public array $visits, public array $missing)
    {
    }
}
