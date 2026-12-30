<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\OpenStreetMap;

use App\Infrastructure\OpenStreetMap\JoinedLines;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JoinedLinesTest extends TestCase
{
    private const array A = [0.0, 0.0];
    private const array B = [0.0, 0.1];
    private const array C = [0.0, 0.2];
    private const array D = [0.0, 0.3];
    private const array E = [0.1, 0.3];

    /** @return iterable<string, array{list<list<array{float, float}>>, list<list<array{float, float}>>}> */
    public static function pieces(): iterable
    {
        $whole = [[self::A, self::B, self::C, self::D]];
        yield 'none' => [[], []];
        yield 'one' => [[[self::A, self::B]], [[self::A, self::B]]];
        yield 'each goes on' => [[[self::A, self::B], [self::B, self::C], [self::C, self::D]], $whole];
        yield 'some are drawn backward' => [[[self::A, self::B], [self::C, self::B], [self::C, self::D]], $whole];
        yield 'the first is drawn backward' => [[[self::B, self::A], [self::B, self::C], [self::D, self::C]], $whole];
        yield 'empty ones' => [[[], [self::A, self::B, self::C], [], [self::C, self::D]], $whole];
        // 0.0004 degrees are 44 meters
        yield 'over a missing crossing' => [
            [[self::A, self::B], [[0.0, 0.1004], self::C]],
            [[self::A, self::B, [0.0, 0.1004], self::C]],
        ];
        yield 'a gap stays, and the way goes on after it' => [
            [[self::B, self::A], [self::D, self::C], [self::D, self::E]],
            [[self::A, self::B], [self::C, self::D, self::E]],
        ];
        yield 'a short piece does not turn the first' => [
            [[self::B, self::A], [[0.0, 0.001], [0.0, 0.002]], [self::C, self::D]],
            [[self::A, self::B], [[0.0, 0.002], [0.0, 0.001]], [self::C, self::D]],
        ];
        yield 'a side of its own for the way back' => [
            [[self::A, self::B], [self::B, self::C], [self::E, self::B], [self::C, self::D]],
            [[self::A, self::B, self::C], [self::B, self::E], [self::D, self::C]],
        ];
    }

    /**
     * @param list<list<array{float, float}>> $pieces
     * @param list<list<array{float, float}>> $wanted
     */
    #[DataProvider('pieces')]
    public function testJoined(array $pieces, array $wanted): void
    {
        self::assertSame($wanted, JoinedLines::of($pieces));
    }
}
