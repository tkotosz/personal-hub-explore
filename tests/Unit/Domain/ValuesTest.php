<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Area;
use App\Domain\CountryCode;
use App\Domain\Day;
use App\Domain\InvalidValue;
use App\Domain\RegionId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The edges of the small values. */
final class ValuesTest extends TestCase
{
    /** @return iterable<string, array{object, bool}> */
    public static function values(): iterable
    {
        yield 'a country' => [CountryCode::from('XW'), true];
        yield 'a country in small letters' => [CountryCode::from('xw'), false];
        yield 'a country of three letters' => [CountryCode::from('XWA'), false];
        yield 'a region' => [RegionId::from('relation/12'), true];
        yield 'a region that is a country' => [RegionId::from('XW'), true];
        yield 'a region without a number' => [RegionId::from('relation/'), false];
        yield 'a region of another kind' => [RegionId::from('way/12'), false];
        yield 'a day' => [Day::from('2024-02-29'), true];
        yield 'a day that never was' => [Day::from('2025-02-29'), false];
        yield 'a day written short' => [Day::from('2025-2-9'), false];
    }

    #[DataProvider('values')]
    public function testWhatIsOne(object $value, bool $isOne): void
    {
        self::assertSame($isOne, !$value instanceof InvalidValue);
    }

    /** @return iterable<string, array{string, float, string}> */
    public static function days(): iterable
    {
        yield 'at noon' => ['2025-12-31T12:00:00Z', 0.0, '2025-12-31'];
        yield 'already the next one in the far east' => ['2025-12-31T16:00:00Z', 140.0, '2026-01-01'];
        yield 'still the one before in the far west' => ['2026-01-01T06:00:00Z', -120.0, '2025-12-31'];
        yield 'a time of another zone' => ['2026-01-01T01:00:00+03:00', 0.0, '2025-12-31'];
    }

    #[DataProvider('days')]
    public function testTheDayAtAPlace(string $time, float $longitude, string $day): void
    {
        self::assertSame($day, Day::at(new DateTimeImmutable($time), $longitude)->asString());
    }

    public function testAWiderArea(): void
    {
        $area = Area::around([[60.0, 10.0], [60.0, 11.0]])->widenedBy(11_120);

        self::assertTrue($area->holds(60.09, 10.5));
        self::assertFalse($area->holds(60.11, 10.5));
        self::assertTrue($area->holds(60.0, 9.81), 'a degree is shorter there');
        self::assertFalse($area->holds(60.0, 9.7));
    }
}
