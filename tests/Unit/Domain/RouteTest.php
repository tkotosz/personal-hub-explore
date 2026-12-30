<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidValue;
use App\Domain\Route;
use PHPUnit\Framework\TestCase;

final class RouteTest extends TestCase
{
    public function testItsLengthIsMeasuredBeforeItIsMadeSimpler(): void
    {
        // a zigzag some 5 meters to each side of a straight way of 1.1 kilometers
        $line = [];
        for ($i = 0; $i <= 100; $i++) {
            $line[] = [$i * 0.0001, $i % 2 === 0 ? 0.0 : 0.00005];
        }

        $route = Route::along([$line], 'lines');

        self::assertInstanceOf(Route::class, $route);
        self::assertTrue($route->isExact);
        self::assertEqualsWithDelta(1243.0, $route->meters, 1.0);
        self::assertCount(1, $route->lines);
        self::assertLessThan(10, count($route->points()[0]));
        self::assertSame([0.0, 0.0], $route->points()[0][0]);
        self::assertSame([0.01, 0.0], $route->points()[0][count($route->points()[0]) - 1]);
    }

    public function testGapsAreNotPartOfItsLength(): void
    {
        $route = Route::along([[[0.0, 0.0], [0.0, 0.01]], [], [[5.0, 5.0]], [[1.0, 0.0], [1.0, 0.0]], [
            [2.0, 0.0],
            [2.01, 0.0],
        ]], 'lines');

        self::assertInstanceOf(Route::class, $route);
        self::assertEqualsWithDelta(2 * 1111.95, $route->meters, 1.0);
        self::assertSame([[[0.0, 0.0], [0.0, 0.01]], [[2.0, 0.0], [2.01, 0.0]]], $route->points());
        self::assertSame(0.0, $route->start()->latitude);
    }

    public function testEveryStopStays(): void
    {
        // on one straight line, where a recorded track would be made simpler
        $stops = [[0.0, 0.0], [0.0, 0.5], [0.0, 1.0]];

        $route = Route::through($stops, 'stops');

        self::assertInstanceOf(Route::class, $route);
        self::assertFalse($route->isExact);
        self::assertSame([$stops], $route->points());
    }

    public function testWhatIsNoRoute(): void
    {
        $line = array_fill(0, 200_001, [1.0, 1.0]);

        self::assertRefused('NO_LINE', Route::along([], 'lines'));
        self::assertRefused('NO_LINE', Route::through([[1.0, 1.0], [1.0, 1.0]], 'lines'));
        self::assertRefused('TOO_LONG', Route::along([$line], 'lines'));
        self::assertRefused('INVALID', Route::along([[[1.0, 1.0], [1.0, 181.0]]], 'lines'));
        self::assertRefused('INVALID', Route::through([[NAN, 1.0], [1.0, 1.0]], 'lines'));
    }

    private static function assertRefused(string $code, Route|InvalidValue $route): void
    {
        self::assertInstanceOf(InvalidValue::class, $route);
        self::assertSame(['lines', $code], [$route->field, $route->code]);
    }
}
