<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Recording;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What is a pause in a recording, and what is not. */
final class RecordingTest extends TestCase
{
    /** @return iterable<string, array{float, int, int}> meters north and seconds to the next point, and the lines */
    public static function steps(): iterable
    {
        yield 'near, after a long rest' => [199.0, 9000, 1];
        yield 'farther, soon' => [201.0, 120, 1];
        yield 'farther, later' => [201.0, 121, 2];
        yield 'too far for a line' => [1001.0, 1, 2];
    }

    #[DataProvider('steps')]
    public function testPauses(float $meters, int $seconds, int $lines): void
    {
        $points = [[10.0, 20.0, 0], [10.0 + $meters / 111_195.0, 20.0, $seconds]];

        self::assertCount($lines, Recording::lines($points));
        self::assertSame($points, array_merge(...Recording::lines($points)));
    }

    public function testWhatIsNoPlaceIsLeftOut(): void
    {
        self::assertSame([], Recording::lines([[91.0, 20.0, 0], [10.0, 181.0, 1]]));
        self::assertSame([[[10.0, 20.0, 1]]], Recording::lines([[91.0, 20.0, 0], [10.0, 20.0, 1]]));
    }
}
