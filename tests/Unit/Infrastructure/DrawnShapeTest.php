<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\EncodedLine;
use App\Domain\Outline;
use App\Infrastructure\DrawnShape;
use App\Tests\Support\InventedWorld;
use PHPUnit\Framework\TestCase;

final class DrawnShapeTest extends TestCase
{
    public function testLeavesOutWhatIsTooSmallToSee(): void
    {
        // a square of a degree with a corner on its western side a few meters off, and an islet of some 50 meters
        $outline = Outline::from([
            [0.0, 0.0, 0.5, 0.0001, 1.0, 0.0, 1.0, 1.0, 0.0, 1.0],
            [2.0, 2.0, 2.0005, 2.0, 2.0005, 2.0005, 2.0, 2.0005],
        ]);
        self::assertInstanceOf(Outline::class, $outline);

        self::assertSame(
            [EncodedLine::of([[0.0, 0.0], [1.0, 0.0], [1.0, 1.0], [0.0, 1.0]])],
            DrawnShape::of($outline),
        );
    }

    public function testAPlaceThatIsTinyIsStillThere(): void
    {
        $tiny = InventedWorld::box(2.0, 2.0005, 2.0, 2.0005);

        self::assertSame($tiny->encoded(), DrawnShape::of($tiny));
    }
}
