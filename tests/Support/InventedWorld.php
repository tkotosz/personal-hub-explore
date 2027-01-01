<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Country;
use App\Domain\CountryCode;
use App\Domain\InvalidValue;
use App\Domain\MapId;
use App\Domain\Outline;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\PlaceId;
use App\Domain\Position;
use App\Domain\Region;
use App\Domain\RegionBorder;
use App\Domain\Town;
use App\Domain\TownBorder;
use App\Domain\TownOnMap;
use App\Infrastructure\InMemory\InMemoryCountries;
use App\Infrastructure\InMemory\InMemoryPeakSource;
use App\Infrastructure\InMemory\InMemoryRegionSource;
use App\Infrastructure\InMemory\InMemoryTownSource;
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
 * Westland's towns, each around the place of its name: Northtown (relation/11) in North, Southtown (relation/12)
 * and Midtown (relation/13) in South. The straight way from Northtown to Southtown crosses Midtown, some 5
 * kilometers from its center. The map gives Eastby (relation/14) too, which is in Eastland.
 *
 * Westland's peaks: Kettle Hill (node/1, 437 meters) in the middle of Northtown, the pass Low Gap (node/2) in the
 * middle of Southtown, and Far Rock (node/3), where nobody goes.
 *
 * The borders that come with the service are not exact: there the two meet at 22.03 degrees east.
 */
final class InventedWorld
{
    /** Its places. */
    private const array PLACES = [
        'Northtown' => [11.5, 21.0],
        'Southtown' => [10.5, 21.0],
        'Midtown' => [10.8, 21.05],
        // in the border of Midtown, on the straight way from Northtown to Southtown
        'the fields of Midtown' => [10.8, 21.0],
        'Easttown' => [11.0, 23.0],
        // in Eastland, but in Westland by the borders that are not exact
        'Bordertown' => [11.0, 22.01],
        'the far north' => [11.9, 20.5],
        // some 20 meters inside Eastland, and some 10 inside North
        'the ridge' => [11.5, 22.0002],
        'just west of the ridge' => [11.5, 21.9999],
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

    public static function townsOnMap(): InMemoryTownSource
    {
        $map = new InMemoryTownSource();
        $map->towns['XW'] = [
            self::townOnMap(12, 'Southtown', self::place('Southtown'), self::box(10.4, 10.6, 20.9, 21.1)),
            self::townOnMap(13, 'Midtown', self::place('Midtown'), self::box(10.6, 11.0, 20.9, 21.1)),
            self::townOnMap(11, 'Northtown', null, self::box(11.4, 11.6, 20.9, 21.1)),
            self::townOnMap(14, 'Eastby', [11.0, 22.1], self::box(10.9, 11.1, 22.0, 22.2)),
        ];

        return $map;
    }

    public static function peaksOnMap(): InMemoryPeakSource
    {
        $map = new InMemoryPeakSource();
        $map->peaks['XW'] = [
            self::peak(1, 'Kettle Hill', 'Northtown', 437),
            self::peak(2, 'Low Gap', 'Southtown', kind: PeakKind::Pass),
            self::peak(3, 'Far Rock', 'the far north'),
        ];

        return $map;
    }

    public static function peak(
        int $number,
        string $name,
        string $place,
        ?int $elevation = null,
        PeakKind $kind = PeakKind::Peak,
    ): Peak {
        return self::peakAt($number, $name, self::place($place), $elevation, $kind);
    }

    /** @param array{float, float} $place */
    public static function peakAt(
        int $number,
        string $name,
        array $place,
        ?int $elevation = null,
        PeakKind $kind = PeakKind::Peak,
    ): Peak {
        return Peak::fromTrusted(
            MapId::fromTrusted("node/$number"),
            $kind,
            $name,
            $elevation,
            Position::fromTrusted(...$place),
        );
    }

    /** @param ?array{float, float} $center */
    public static function townOnMap(int $number, string $name, ?array $center, Outline $outline): TownOnMap
    {
        return new TownOnMap(PlaceId::fromTrusted("relation/$number"), $name, $center, $outline);
    }

    /** @param ?array{float, float} $center */
    public static function town(int $number, Region $region, string $name, ?array $center, Outline $outline): TownBorder
    {
        return new TownBorder(new Town(PlaceId::fromTrusted("relation/$number"), $region, $name), $center, $outline);
    }

    public static function region(int $number, string $name, Outline $outline, string $country = 'XW'): RegionBorder
    {
        return new RegionBorder(
            new Region(PlaceId::fromTrusted("relation/$number"), CountryCode::fromTrusted($country), $name),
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

    /** The id of the country, region or town with a name. */
    public static function idOf(string $name): string
    {
        return match ($name) {
            'Westland' => 'XW',
            'Eastland' => 'XE',
            'North' => 'relation/1',
            'South' => 'relation/2',
            'Northtown' => 'relation/11',
            'Southtown' => 'relation/12',
            'Midtown' => 'relation/13',
            'Kettle Hill' => 'node/1',
            'Low Gap' => 'node/2',
            'Far Rock' => 'node/3',
            // the first one a scenario adds to the map
            'Kettle Hill / Teakogel' => 'node/4',
            default => throw new LogicException("There is no $name in the invented world"),
        };
    }
}
