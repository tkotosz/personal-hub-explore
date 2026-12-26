<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Area;
use App\Domain\InvalidValue;
use App\Domain\Outline;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OutlineTest extends TestCase
{
    /** @return iterable<string, array{float, float, bool}> */
    public static function places(): iterable
    {
        yield 'in the middle' => [0.5, 0.5, true];
        yield 'in the notch' => [2.5, 1.5, false];
        yield 'beside the notch' => [2.5, 0.5, true];
        yield 'in the hole' => [1.5, 1.5, false];
        yield 'in the other part' => [10.5, 10.5, true];
        yield 'between the parts' => [5.0, 5.0, false];
        yield 'level with a corner, outside' => [1.0, -1.0, false];
        yield 'level with a corner, inside' => [1.0, 0.5, true];
    }

    #[DataProvider('places')]
    public function testTellsWhatIsInside(float $latitude, float $longitude, bool $isInside): void
    {
        self::assertSame($isInside, self::outline()->holds($latitude, $longitude));
    }

    public function testTheAreaAroundIt(): void
    {
        self::assertEquals(new Area(0.0, 11.0, 0.0, 11.0), self::outline()->area());
    }

    public function testTheWayToItsBorder(): void
    {
        $outline = self::outline();

        self::assertEqualsWithDelta(11_120, $outline->metersFrom(-0.1, 1.5), 1, 'south of it');
        self::assertEqualsWithDelta(11_120, $outline->metersFrom(0.1, 1.5), 1, 'within it');
        self::assertEqualsWithDelta(15_725, $outline->metersFrom(-0.1, -0.1), 5, 'off a corner');
        self::assertEqualsWithDelta(11_120 * cos(deg2rad(10.5)), $outline->metersFrom(10.5, 11.1), 5, 'east of a part');
    }

    public function testItComesBackFromItsLines(): void
    {
        self::assertEquals(self::outline(), Outline::fromTrusted(self::outline()->encoded()));
    }

    /** @return iterable<string, array{list<list<float>>}> */
    public static function broken(): iterable
    {
        yield 'nothing' => [[]];
        yield 'a line' => [[[1.0, 1.0, 2.0, 2.0]]];
        yield 'half a corner' => [[[1.0, 1.0, 2.0, 2.0, 3.0, 1.0, 4.0]]];
    }

    /** @param list<list<float>> $rings */
    #[DataProvider('broken')]
    public function testIsClosedAroundSomething(array $rings): void
    {
        self::assertInstanceOf(InvalidValue::class, Outline::from($rings));
    }

    /** A shape like a U, with a hole in it and a second part. */
    private static function outline(): Outline
    {
        $outline = Outline::from([
            [0.0, 0.0, 3.0, 0.0, 3.0, 1.0, 2.0, 1.0, 2.0, 2.0, 3.0, 2.0, 3.0, 3.0, 0.0, 3.0],
            [1.2, 1.2, 1.8, 1.2, 1.8, 1.8, 1.2, 1.8],
            [10.0, 10.0, 11.0, 10.0, 11.0, 11.0, 10.0, 11.0],
        ]);
        self::assertInstanceOf(Outline::class, $outline);

        return $outline;
    }
}
