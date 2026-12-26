<?php

declare(strict_types=1);

namespace App\Domain;

/** A country with its border, exact to a few kilometers: to draw it, and for a first guess of what lies in it. */
final readonly class Country
{
    public function __construct(
        public CountryCode $code,
        public string $name,
        public Outline $outline,
    ) {
    }
}
