<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\CountryAt;
use App\Domain\CountryCode;
use App\Domain\Position;
use App\Tests\Support\InventedWorld;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The country of a point, by the borders that are not exact. */
final class CountryAtTest extends TestCase
{
    /** @return iterable<array{string, ?string}> */
    public static function places(): iterable
    {
        yield ['Northtown', 'XW'];
        yield ['Easttown', 'XE'];
        yield ['the southern bay', 'XW'];
        yield ['the open sea', null];
    }

    #[DataProvider('places')]
    public function testTheCountryOfAPlace(string $place, ?string $country): void
    {
        $found = new CountryAt(InventedWorld::countries())->find(self::position($place));

        self::assertSame($country, $found?->asString());
    }

    public function testAMovedSpotKeepsItsCountryWhileItIsInIt(): void
    {
        $countryAt = new CountryAt(InventedWorld::countries());
        $west = CountryCode::fromTrusted('XW');

        self::assertSame($west, $countryAt->after($west, self::position('Midtown')));
        self::assertSame('XE', $countryAt->after($west, self::position('Easttown'))?->asString());
        self::assertSame('XE', $countryAt->after(null, self::position('Easttown'))?->asString());
    }

    private static function position(string $place): Position
    {
        return Position::fromTrusted(...InventedWorld::place($place));
    }
}
