<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Day;
use App\Domain\DayThere;
use App\Domain\ExploredSummit;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\SummitDay;
use App\Tests\Support\InventedWorld;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

final class ExploredSummitTest extends TestCase
{
    public function testADayIsTheOneAnActivityBeganOn(): void
    {
        $hill = InventedWorld::peak(1, 'Kettle Hill', 'Northtown', 437);

        [$summit] = ExploredSummit::all([
            // up in the dark, with a photo just before the top
            self::day($hill, '2026-05-01', '2026-05-02 05:00', ['a1'], []),
            self::day($hill, '2026-05-02', '2026-05-02 04:55', [], ['p1']),
        ], []);

        self::assertSame('2026-05-01', $summit->firstDay()?->asString());
        self::assertSame('2026-05-02', $summit->lastDay()?->asString());
    }

    public function testThoseOfOneDayAreInTheOrderOfTheDay(): void
    {
        $hill = InventedWorld::peak(1, 'Kettle Hill', 'Northtown', 437);
        $rock = InventedWorld::peak(3, 'Far Rock', 'the far north');

        self::assertSame(['Far Rock', 'Kettle Hill'], array_map(
            static fn (ExploredSummit $summit): string => $summit->peak->name,
            ExploredSummit::all([
                self::day($hill, '2026-05-01', '2026-05-01 09:00', ['a1'], []),
                self::day($rock, '2026-05-01', '2026-05-01 11:00', ['a1'], []),
            ], []),
        ), 'the latest new one first');
    }

    public function testAPassNamedAfterItsPeakIsAnotherSummit(): void
    {
        $hill = InventedWorld::peakAt(1, 'Kettle Hill', [11.5, 21.0], 437);
        $pass = InventedWorld::peakAt(2, 'Kettle Hill Pass', [11.501, 21.0], 380, PeakKind::Pass);

        $summits = ExploredSummit::all([
            self::day($hill, '2026-05-02', '2026-05-02 09:00', [], ['p1']),
            self::day($pass, '2026-05-01', '2026-05-01 09:00', [], ['p2']),
        ], [$pass]);

        self::assertSame(
            [[true, false], [false, true]],
            array_map(static fn (ExploredSummit $one): array => [$one->isReached(), $one->ignoresPhotos], $summits),
        );
    }

    /**
     * @param list<string> $activities
     * @param list<string> $photos
     */
    private static function day(Peak $peak, string $day, string $at, array $activities, array $photos): SummitDay
    {
        $there = new DayThere(Day::fromTrusted($day), $activities, $photos);

        return new SummitDay($peak, $there, new DateTimeImmutable("$at UTC"));
    }
}
