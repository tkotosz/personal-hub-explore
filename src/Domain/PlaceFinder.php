<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Says in which regions and countries a route or a photo was.
 *
 * The borders of the countries that come with the service are exact to a few kilometers only, so they give a
 * first guess. The regions decide: their borders are exact. A point in none of the known regions asks for those of
 * the countries near it, until every country near it is known. Then it is off the coast, and counts for the
 * nearest region within COAST_METERS.
 */
final class PlaceFinder
{
    public const float COAST_METERS = 10_000.0;

    private string $version = '';

    /** @var array<string, list<array{Area, RegionBorder}>> by country; only those whose regions were read */
    private array $regions = [];

    /** @var array<string, true> the countries whose regions were read */
    private array $read = [];

    /** @var ?list<array{Area, Country}> each with the area it can be the nearest one in */
    private ?array $countries = null;

    public function __construct(private readonly Countries $all, private readonly Regions $kept)
    {
    }

    /** @param list<array{float, float}> $points latitudes and longitudes, in degrees */
    public function find(array $points): Found
    {
        if ($points === []) {
            return new Found([], []);
        }
        $this->refresh();
        $area = Area::around($points);
        $countries = [];
        foreach ($this->countries ??= $this->withAreas() as [$around, $country]) {
            if ($around->overlaps($area)) {
                $countries[] = $country;
            }
        }
        $regions = $this->regionsNear($countries);
        $overlapping = array_values(array_filter($regions, static fn (array $r): bool => $r[0]->overlaps($area)));

        $visits = $missing = [];
        $last = null;
        foreach ($points as [$latitude, $longitude]) {
            // the next point of a route is mostly where the one before was
            if ($last !== null && $last->outline->holds($latitude, $longitude)) {
                continue;
            }
            $last = self::holding($overlapping, $latitude, $longitude);
            if ($last !== null) {
                $visits[$last->region->id->asString()] = new Visit($last->region->country, $last->region->id);
                continue;
            }
            $found = $this->outside($countries, $regions, $latitude, $longitude);
            foreach ($found->visits as $visit) {
                $visits[$visit->region?->asString() ?? '?' . $visit->country->asString()] = $visit;
            }
            foreach ($found->missing as $country) {
                $missing[$country->asString()] = $country;
            }
        }

        return new Found(array_values($visits), array_values($missing));
    }

    /**
     * A point that is in no known region.
     *
     * @param list<Country> $countries
     * @param list<array{Area, RegionBorder}> $regions
     */
    private function outside(array $countries, array $regions, float $latitude, float $longitude): Found
    {
        $near = [];
        foreach ($countries as $country) {
            if ($country->outline->holds($latitude, $longitude)) {
                if (!isset($this->read[$country->code->asString()])) {
                    return new Found([new Visit($country->code, null)], [$country->code]);
                }
                continue;
            }
            $meters = $country->outline->metersFrom($latitude, $longitude);
            if ($meters <= self::COAST_METERS && !isset($this->read[$country->code->asString()])) {
                $near[] = [$meters, $country->code];
            }
        }
        if ($near !== []) {
            usort($near, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

            return new Found([new Visit($near[0][1], null)], array_column($near, 1));
        }

        $nearest = null;
        $least = self::COAST_METERS;
        foreach ($regions as [$area, $border]) {
            if (!$area->widenedBy($least)->holds($latitude, $longitude)) {
                continue;
            }
            $meters = $border->outline->metersFrom($latitude, $longitude);
            if ($meters <= $least) {
                [$least, $nearest] = [$meters, $border->region];
            }
        }

        return new Found($nearest === null ? [] : [new Visit($nearest->country, $nearest->id)], []);
    }

    /** @param list<array{Area, RegionBorder}> $regions */
    private static function holding(array $regions, float $latitude, float $longitude): ?RegionBorder
    {
        foreach ($regions as [$area, $border]) {
            if ($area->holds($latitude, $longitude) && $border->outline->holds($latitude, $longitude)) {
                return $border;
            }
        }

        return null;
    }

    /**
     * @param list<Country> $countries
     * @return list<array{Area, RegionBorder}>
     */
    private function regionsNear(array $countries): array
    {
        $near = [];
        foreach ($countries as $country) {
            $code = $country->code->asString();
            if (isset($this->read[$code])) {
                $this->regions[$code] ??= array_map(
                    static fn (RegionBorder $border): array => [$border->outline->area(), $border],
                    $this->kept->borders($country->code),
                );
                array_push($near, ...$this->regions[$code]);
            }
        }

        return $near;
    }

    /** The regions as they are kept now. */
    private function refresh(): void
    {
        $version = $this->kept->version();
        if ($version !== $this->version) {
            $this->version = $version;
            $this->regions = [];
            $this->read = array_fill_keys(array_keys($this->kept->counts()), true);
        }
    }

    /** @return list<array{Area, Country}> */
    private function withAreas(): array
    {
        return array_map(
            static fn (Country $country): array => [
                $country->outline->area()->widenedBy(self::COAST_METERS),
                $country,
            ],
            $this->all->all(),
        );
    }
}
