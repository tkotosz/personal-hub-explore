<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The countries whose towns are read, and those whose peaks are: settings of the service. The number of a country's
 * towns has to be checked first.
 */
final readonly class PickedCountries
{
    /**
     * @param list<CountryCode> $towns
     * @param list<CountryCode> $peaks
     */
    public function __construct(public array $towns, public array $peaks)
    {
    }

    /** Each such as "FR, ES"; a mistake there is one of whoever runs the service, so it throws. */
    public static function fromSettings(string $towns, string $peaks): self
    {
        return new self(self::countries($towns), self::countries($peaks));
    }

    /** @return list<CountryCode> */
    private static function countries(string $codes): array
    {
        $all = array_filter(array_map(trim(...), explode(',', $codes)), static fn (string $code): bool => $code !== '');

        return array_map(CountryCode::fromTrusted(...), array_values($all));
    }
}
