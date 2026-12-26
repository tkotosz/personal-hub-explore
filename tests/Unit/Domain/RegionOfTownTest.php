<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\EncodedLine;
use App\Domain\Outline;
use App\Domain\RegionOfTown;
use App\Tests\Support\InventedWorld;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RegionOfTownTest extends TestCase
{
    /** @return iterable<string, array{?array{float, float}, Outline, ?string}> */
    public static function towns(): iterable
    {
        $mostlySouth = InventedWorld::box(10.5, 11.1, 21.0, 21.2);
        yield 'its center decides' => [[11.05, 21.1], $mostlySouth, 'North'];
        yield 'most of its corners' => [null, Outline::fromTrusted(self::ring(
            [10.5, 21.0],
            [10.8, 21.0],
            [11.1, 21.1],
            [10.8, 21.2],
        )), 'South'];
        yield 'a neighbor' => [[11.0, 23.0], InventedWorld::box(10.9, 11.1, 21.9, 23.1), null];
        yield 'a neighbor without a center' => [null, InventedWorld::box(10.9, 11.1, 22.1, 23.1), null];
    }

    /** @param ?array{float, float} $center */
    #[DataProvider('towns')]
    public function testTheRegionOfATown(?array $center, Outline $outline, ?string $region): void
    {
        $regionOf = new RegionOfTown(InventedWorld::map()->regions['XW']);

        self::assertSame($region, $regionOf->of(InventedWorld::townOnMap(20, 'Town', $center, $outline))?->name);
    }

    /**
     * @param array{float, float} ...$corners
     * @return list<string>
     */
    private static function ring(array ...$corners): array
    {
        return [EncodedLine::of(array_values($corners))];
    }
}
