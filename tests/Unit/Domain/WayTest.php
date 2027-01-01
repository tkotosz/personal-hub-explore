<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\EncodedLine;
use App\Domain\Near;
use App\Domain\Position;
use App\Domain\Route;
use App\Domain\Spot;
use App\Domain\SpotKind;
use App\Domain\SpotName;
use App\Domain\Uuid;
use App\Domain\Way;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** Around the equator, where a hundredth of a degree is 1112 meters both ways. */
final class WayTest extends TestCase
{
    private const array EASTWARD = [[[0.0, 0.0], [0.0, 0.1]]];

    /** @return iterable<string, array{list<list<array{float, float}>>, list<list<array{float, float}>>, ?list<?float>}> */
    public static function ways(): iterable
    {
        yield 'crossing' => [self::EASTWARD, [[[-0.01, 0.03], [0.02, 0.03]]], [0.0, 3336.0, 1112.0]];
        yield 'one going on where the other ends' => [
            self::EASTWARD,
            [[[0.0, 0.1], [0.05, 0.1]]],
            [0.0, 11_120.0, 0.0],
        ];
        yield 'so near that they meet' => [self::EASTWARD, [[[0.0004, 0.02], [0.03, 0.02]]], [0.0, 2224.0, 0.0]];
        yield 'side by side' => [self::EASTWARD, [[[0.01, 0.05], [0.01, 0.09]]], [1112.0, 5560.0, 0.0]];
        yield 'the end of the first is nearest' => [
            self::EASTWARD,
            [[[-0.05, 0.12], [0.05, 0.12]]],
            [2224.0, 11_120.0, 5560.0],
        ];
        yield 'in the second line, after a gap' => [
            [[[1.0, 0.0], [1.0, 0.01]], [[0.0, 0.0], [0.0, 0.1]]],
            [[[0.01, 0.05]]],
            [1112.0, 1112.0 + 5560.0, null],
        ];
        yield 'a point beside a route' => [[[[0.01, 0.05]]], self::EASTWARD, [1112.0, null, 5560.0]];
        yield 'two points' => [[[[0.01, 0.05]]], [[[0.01, 0.06]]], [1112.0, null, null]];
        yield 'too far' => [self::EASTWARD, [[[0.03, 0.05]]], null];
        yield 'too far, though in the area around it' => [[[[0.0, 0.0], [0.2, 0.2]]], [[[0.15, 0.05]]], null];
    }

    /**
     * @param list<list<array{float, float}>> $one
     * @param list<list<array{float, float}>> $other
     * @param ?list<?float> $wanted the meters between them, along the one and along the other
     */
    #[DataProvider('ways')]
    public function testWhereTwoAreNearest(array $one, array $other, ?array $wanted): void
    {
        self::assertNear($wanted, Way::of(self::spot($one))->nearest(Way::of(self::spot($other)), 3000.0));
        $back = $wanted === null ? null : [$wanted[0], $wanted[2] ?? null, $wanted[1] ?? null];
        $near = Way::of(self::spot($other))->nearest(Way::of(self::spot($one)), 3000.0);
        self::assertSame($back === null, $near === null);
        self::assertEqualsWithDelta($back[0] ?? null, $near?->meters, 3.0, 'as far from the other side');
    }

    public function testAlongIsCountedInTheMetersOfTheRoute(): void
    {
        // the route is a tenth longer than the line that is left of it
        $spot = self::spot([])->withRoute(Route::fromTrusted(true, 12_232.0, [
            EncodedLine::of([[0.0, 0.0], [0.0, 0.1]]),
        ]), null);

        self::assertNear([0.0, 6116.0, null], Way::of($spot)->nearest(Way::of(self::spot([[[0.0, 0.05]]])), 100.0));
    }

    /** @param ?list<?float> $wanted */
    private static function assertNear(?array $wanted, ?Near $near): void
    {
        $found = $near === null ? null : [$near->meters, $near->along, $near->alongOther];
        self::assertEqualsWithDelta($wanted, $found, 3.0);
    }

    /** @param list<list<array{float, float}>> $lines a line of one point: the point of a spot without a route */
    private static function spot(array $lines): Spot
    {
        $place = $lines[0][0] ?? [0.0, 0.0];
        $spot = new Spot(
            Uuid::fromTrusted('0198c2a0-0000-4000-8000-000000000001'),
            SpotName::fromTrusted('Somewhere'),
            SpotKind::Route,
            Position::fromTrusted(...$place),
            null,
            null,
            null,
            false,
            false,
            [],
            new DateTimeImmutable('2026-05-10T12:00:00Z'),
        );
        $route = Route::along($lines, 'lines');

        return $route instanceof Route ? $spot->withRoute($route, null) : $spot;
    }
}
