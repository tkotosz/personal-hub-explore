<?php

declare(strict_types=1);

namespace App\Domain;

/** The country a point is in, by the borders that come with the service: near a border not exactly. */
final readonly class CountryAt
{
    /** Off the coast, a point this near still counts for the country. */
    private const float COAST_METERS = 10_000.0;

    public function __construct(private Countries $countries)
    {
    }

    public function find(Position $position): ?CountryCode
    {
        $nearest = null;
        $least = self::COAST_METERS;
        foreach ($this->countries->all() as $country) {
            if (
                !$country->outline->area()->widenedBy(self::COAST_METERS)
                    ->holds($position->latitude, $position->longitude)
            ) {
                continue;
            }
            if ($country->outline->holds($position->latitude, $position->longitude)) {
                return $country->code;
            }
            $meters = $country->outline->metersFrom($position->latitude, $position->longitude);
            if ($meters <= $least) {
                [$least, $nearest] = [$meters, $country->code];
            }
        }

        return $nearest;
    }

    /** After a spot was moved: the country it had, as long as it is still in it. */
    public function after(?CountryCode $before, Position $position): ?CountryCode
    {
        $country = $before === null ? null : $this->countries->of($before);

        return $country !== null && $country->outline->holds($position->latitude, $position->longitude)
            ? $before
            : $this->find($position);
    }
}
