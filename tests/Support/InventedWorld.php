<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Country;
use App\Domain\CountryCode;
use App\Domain\InvalidValue;
use App\Domain\Outline;
use App\Domain\Region;
use App\Domain\RegionBorder;
use App\Domain\RegionId;
use App\Infrastructure\InMemory\InMemoryCountries;
use App\Infrastructure\InMemory\InMemoryRegionSource;
use LogicException;

/**
 * A world made up for the tests, two countries on an island, a square of two degrees each:
 *
 *              20        22        24 degrees east
 *     12 north +---------+---------+
 *              |  North  |         |
 *           11 +---------+ Eastland|     Westland (XW) has two regions, North (relation/1) and
 *              |  South  |         |     South (relation/2). Eastland (XE) has none.
 *           10 +---------+---------+
 *
 * The borders that come with the service are not exact: there the two meet at 22.03 degrees east.
 */
final class InventedWorld
{
    /** Its places. */
    private const array PLACES = [
        'Northtown' => [11.5, 21.0],
        'Southtown' => [10.5, 21.0],
        'Easttown' => [11.0, 23.0],
        // in Eastland, but in Westland by the borders that are not exact
        'Bordertown' => [11.0, 22.01],
        // some 5 kilometers off South
        'the southern bay' => [9.95, 21.0],
        // some 110 kilometers off it
        'the open sea' => [9.0, 21.0],
    ];

    private function __construct()
    {
    }

    public static function countries(): InMemoryCountries
    {
        $countries = new InMemoryCountries();
        $countries->add(new Country(CountryCode::fromTrusted('XW'), 'Westland', self::box(10.0, 12.0, 20.0, 22.03)));
        $countries->add(new Country(CountryCode::fromTrusted('XE'), 'Eastland', self::box(10.0, 12.0, 22.03, 24.0)));

        return $countries;
    }

    public static function map(): InMemoryRegionSource
    {
        $map = new InMemoryRegionSource();
        $map->regions['XW'] = [
            self::region(1, 'North', self::box(11.0, 12.0, 20.0, 22.0)),
            self::region(2, 'South', self::box(10.0, 11.0, 20.0, 22.0)),
        ];

        $map->countries['XE'] = self::box(10.0, 12.0, 22.0, 24.0);

        return $map;
    }

    public static function region(int $number, string $name, Outline $outline, string $country = 'XW'): RegionBorder
    {
        return new RegionBorder(
            new Region(RegionId::fromTrusted("relation/$number"), CountryCode::fromTrusted($country), $name),
            $outline,
        );
    }

    public static function box(float $south, float $north, float $west, float $east): Outline
    {
        $box = Outline::from([[$south, $west, $north, $west, $north, $east, $south, $east]]);

        return $box instanceof InvalidValue ? throw new LogicException($box->message) : $box;
    }

    /** @return array{float, float} */
    public static function place(string $name): array
    {
        return self::PLACES[$name] ?? throw new LogicException("There is no $name in the invented world");
    }

    /** The id of the country or region with a name. */
    public static function idOf(string $name): string
    {
        return match ($name) {
            'Westland' => 'XW',
            'Eastland' => 'XE',
            'North' => 'relation/1',
            'South' => 'relation/2',
            default => throw new LogicException("There is no $name in the invented world"),
        };
    }
}
