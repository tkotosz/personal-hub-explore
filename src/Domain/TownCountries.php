<?php

declare(strict_types=1);

namespace App\Domain;

/** The countries whose towns are read: a setting of the service, as each one has to be checked first. */
final readonly class TownCountries
{
    /** @param list<CountryCode> $all */
    public function __construct(public array $all)
    {
    }

    /** @param string $codes such as "FR, ES"; a mistake there is one of whoever runs the service, so it throws */
    public static function fromSetting(string $codes): self
    {
        $all = array_filter(array_map(trim(...), explode(',', $codes)), static fn (string $code): bool => $code !== '');

        return new self(array_map(CountryCode::fromTrusted(...), array_values($all)));
    }
}
