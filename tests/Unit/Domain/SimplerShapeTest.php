<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\EncodedLine;
use App\Domain\SimplerShape;
use PHPUnit\Framework\TestCase;

final class SimplerShapeTest extends TestCase
{
    /** A square of a degree. */
    private const array ISLAND = [[0.0, 0.0], [1.0, 0.0], [1.0, 1.0], [0.0, 1.0]];

    public function testFewerCornersAndFourDecimals(): void
    {
        $island = [[0.00004, 0.0], [0.5, 0.0044], ...array_slice(self::ISLAND, 1)];

        self::assertSame(
            [EncodedLine::of(self::ISLAND, 4)],
            SimplerShape::of([EncodedLine::of($island)], 500.0),
            'the corner some 490 meters off is left out',
        );
        self::assertSame(
            [EncodedLine::of([[0.0, 0.0], [0.5, 0.0044], ...array_slice(self::ISLAND, 1)], 4)],
            SimplerShape::of([EncodedLine::of($island)], 400.0),
        );
    }

    public function testAnOutlineSmallerThanTheToleranceGoes(): void
    {
        // some 330 meters wide, and as wide but a degree long
        [$islet, $reef] = [self::box(2.0, 2.0, 0.003, 0.003), self::box(3.0, 2.0, 0.003, 1.0)];
        $rings = [$islet, EncodedLine::of(self::ISLAND), $reef];

        self::assertSame([EncodedLine::of(self::ISLAND, 4)], SimplerShape::of($rings, 500.0));
        self::assertCount(3, SimplerShape::of($rings, 100.0));
    }

    public function testTheLargestAlwaysStays(): void
    {
        [$small, $large, $tiny] = [
            self::box(2.0, 2.0, 0.003, 0.003),
            self::box(2.1, 2.0, 0.004, 0.004),
            self::box(2.2, 2.0, 0.00001, 0.00001),
        ];

        $shape = SimplerShape::of([$small, $large], 1000.0);
        self::assertCount(1, $shape);
        self::assertStringStartsWith(EncodedLine::of([[2.1, 2.0]], 4) ?: 'none', $shape[0]);
        self::assertGreaterThan(2, count(EncodedLine::read($shape[0])), 'a place, not a line');
        self::assertCount(1, SimplerShape::of([$tiny], 1000.0));
        self::assertSame([], SimplerShape::of([], 1000.0));
    }

    private static function box(float $south, float $west, float $height, float $width): string
    {
        return EncodedLine::of([
            [$south, $west],
            [$south + $height, $west],
            [$south + $height, $west + $width],
            [$south, $west + $width],
        ]);
    }
}
