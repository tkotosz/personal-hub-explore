<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\CountryCode;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\Recording;
use App\Domain\SummitFinder;
use App\Domain\SummitVisit;
use App\Infrastructure\InMemory\InMemoryPeaks;
use App\Tests\Support\InventedWorld;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** How close is close enough. One degree of latitude is 111,195 meters: 0.0009 degrees are 100 meters. */
final class SummitFinderTest extends TestCase
{
    /** 8:00 */
    private const int START = 1_777_622_400;

    /** @return iterable<string, array{float, bool}> */
    public static function distances(): iterable
    {
        yield 'on it' => [0.0, true];
        yield '69 meters beside it' => [69.0, true];
        yield '71 meters beside it' => [71.0, false];
    }

    #[DataProvider('distances')]
    public function testReachedWithin70MetersOfTheLine(float $meters, bool $reached): void
    {
        // west to east, the peak between two points 200 meters apart
        $latitude = 10.5 + $meters / 111_195;
        $visits = $this->find([$this->hill()], [0, $latitude, 20.9991], [60, $latitude, 21.0009]);

        self::assertCount($reached ? 1 : 0, $visits);
        if ($reached) {
            self::assertEqualsWithDelta($meters, $visits[0]->meters, 0.5);
            self::assertSame('08:00:30', $visits[0]->reachedAt->format('H:i:s'));
        }
    }

    /** @return iterable<string, array{float, ?int, ?float, ?float, bool}> */
    public static function heights(): iterable
    {
        yield 'as high as the summit' => [99.0, 437, 437.0, 437.0, true];
        yield 'too far away, as high as it is' => [101.0, 437, 437.0, 437.0, false];
        yield '10 meters lower' => [99.0, 437, 427.0, 427.0, true];
        yield '11 meters lower' => [99.0, 437, 426.0, 426.0, false];
        yield '10 meters higher' => [99.0, 437, 447.0, 447.0, true];
        yield '11 meters higher' => [99.0, 437, 448.0, 448.0, false];
        yield 'the height where it was closest, halfway' => [99.0, 437, 407.0, 467.0, true];
        yield 'as high only at the end of the line' => [99.0, 437, 377.0, 437.0, false];
        yield 'the map does not say how high' => [99.0, null, 437.0, 437.0, false];
        yield 'the recording does not say how high' => [99.0, 437, null, null, false];
        yield 'no height at the start of the line' => [99.0, 437, null, 437.0, false];
        yield 'no height at the end of the line' => [99.0, 437, 437.0, null, false];
        yield 'close enough, far below it' => [69.0, 437, 300.0, 300.0, true];
    }

    #[DataProvider('heights')]
    public function testReachedWithin100MetersAtTheHeightOfTheSummit(
        float $meters,
        ?int $summit,
        ?float $from,
        ?float $to,
        bool $reached,
    ): void {
        $latitude = 10.5 + $meters / 111_195;
        $hill = InventedWorld::peakAt(1, 'Kettle Hill', [10.5, 21.0], $summit);

        self::assertCount($reached ? 1 : 0, $this->find(
            [$hill],
            [0, $latitude, 20.9991, $from],
            [60, $latitude, 21.0009, $to],
        ));
    }

    /** @return iterable<string, array{float, ?float, bool}> */
    public static function ways(): iterable
    {
        yield 'over it, far from its point' => [249.0, 437.0, true];
        yield 'too far away' => [251.0, 437.0, false];
        yield 'on a road below it' => [249.0, 426.0, false];
        yield 'the recording does not say how high' => [101.0, null, false];
        yield 'close to its point, whatever the height' => [69.0, null, true];
    }

    #[DataProvider('ways')]
    public function testAPassIsWideSoAtItsHeightItIsReachedFromFartherAway(
        float $meters,
        ?float $height,
        bool $reached,
    ): void {
        $latitude = 10.5 + $meters / 111_195;
        $pass = InventedWorld::peakAt(1, 'Fog Pass', [10.5, 21.0], 437, PeakKind::Pass);

        self::assertCount($reached ? 1 : 0, $this->find(
            [$pass],
            [0, $latitude, 20.9991, $height],
            [60, $latitude, 21.0009, $height],
        ));
    }

    public function testAMomentCloserByButTooLowDoesNotHideOneAtTheHeightOfTheSummit(): void
    {
        // 80 meters away on a road below it, then 95 meters away at its height
        $visits = $this->find(
            [InventedWorld::peakAt(1, 'Kettle Hill', [10.5, 21.0], 437)],
            [0, 10.5 + 80 / 111_195, 21.0, 380.0],
            [3600, 10.52, 21.0, 380.0],
            [7200, 10.5 - 95 / 111_195, 21.0, 436.0],
        );

        self::assertCount(1, $visits);
        self::assertSame('10:00:00', $visits[0]->reachedAt->format('H:i:s'));
        self::assertEqualsWithDelta(95.0, $visits[0]->meters, 0.5);
    }

    public function testNoLineIsDrawnOverAPauseButThePointAfterItCounts(): void
    {
        self::assertCount(1, $this->find([$this->hill()], [0, 10.4982, 21.0], [60, 10.5018, 21.0]));
        self::assertSame([], $this->find([$this->hill()], [0, 10.4982, 21.0], [121, 10.5018, 21.0]));
        self::assertCount(1, $this->find([$this->hill()], [0, 10.4, 21.0], [3600, 10.5, 21.0]));
    }

    public function testAVisitIsTheClosestMomentAndCountsOnce(): void
    {
        $visits = $this->find(
            [$this->hill()],
            [0, 10.5004, 21.0],
            [60, 10.5030, 21.0],
            [120, 10.5001, 21.0],
            [180, 10.5030, 21.0],
        );

        self::assertCount(1, $visits);
        self::assertSame('08:02:00', $visits[0]->reachedAt->format('H:i:s'));
    }

    public function testTwoEntriesOfOneSummitCountOnceTheCloserOne(): void
    {
        $way = [[0, 10.5000, 21.0], [60, 10.5009, 21.0]];
        $near = InventedWorld::peakAt(1, 'Kettle Hill', [10.5000, 21.0001]);
        $far = InventedWorld::peakAt(2, 'KETTLE HILL / Teakogel', [10.5009, 21.0005]);
        $other = InventedWorld::peakAt(3, 'Lantern Rock', [10.5009, 21.0005]);

        self::assertSame(['Kettle Hill'], self::names($this->find([$far, $near], ...$way)));
        self::assertSame(['Kettle Hill', 'Lantern Rock'], self::names($this->find([$other, $near], ...$way)));
    }

    public function testTwoSummitsOfTheSameNameFarApartAreTwo(): void
    {
        $peaks = [$this->hill(), InventedWorld::peakAt(2, 'Kettle Hill', [10.5080, 21.0])];

        self::assertCount(2, $this->find($peaks, [0, 10.5000, 21.0], [60, 10.5040, 21.0], [120, 10.5080, 21.0]));
    }

    public function testFindsPeaksOnBothSidesOfTheEquatorAndGreenwich(): void
    {
        $peaks = [
            InventedWorld::peakAt(1, 'Zero Peak', [0.0001, 0.0001]),
            InventedWorld::peakAt(2, 'Other Peak', [-0.0001, -0.0001]),
        ];

        self::assertCount(2, $this->find($peaks, [0, 0.0002, 0.0002], [9, -0.0002, -0.0002]));
    }

    public function testAVisitBeforeToAPeakTheMapHasNoMoreStaysUnlessItHasTheSameSummit(): void
    {
        $gone = new SummitVisit(
            InventedWorld::peakAt(9, 'Kettle Hill', [10.5, 21.0]),
            new DateTimeImmutable('@' . self::START),
            0.0,
        );
        $line = [[10.5, 21.0, self::START + 60]];
        $finder = $this->finder(InventedWorld::peakAt(1, 'Lantern Rock', [10.5, 21.0]));
        self::assertSame(['Kettle Hill', 'Lantern Rock'], self::names($finder->find([$line], [$gone])));

        $found = $this->finder(InventedWorld::peakAt(1, 'Kettle Hill', [10.5003, 21.0]))->find([$line], [$gone]);
        self::assertCount(1, $found);
        self::assertSame('node/1', $found[0]->peak->id->asString());
    }

    public function testALongWayOverManyBlocksAndBack(): void
    {
        $finder = $this->finder($this->hill());
        $atTheHill = [[10.5, 21.0, self::START]];
        // farther than the blocks it holds
        $away = [];
        for ($longitude = 30.0; $longitude < 75.0; $longitude += 0.2) {
            $away[] = [[10.0, $longitude, self::START]];
        }

        self::assertSame(['Kettle Hill'], self::names($finder->find([$atTheHill])));
        self::assertSame([], $finder->find($away));
        self::assertSame(['Kettle Hill'], self::names($finder->find([$atTheHill])));
    }

    public function testThePeaksAsTheyAreNow(): void
    {
        $peaks = new InMemoryPeaks();
        $finder = new SummitFinder($peaks);
        $lines = [[[10.5, 21.0, self::START]]];
        self::assertSame([], $finder->find($lines));

        $west = CountryCode::fromTrusted('XW');
        $peaks->keep($west, [$this->hill()], new DateTimeImmutable());
        self::assertSame(['Kettle Hill'], self::names($finder->find($lines)));

        $peaks->keep($west, [InventedWorld::peakAt(2, 'Lantern Rock', [10.5, 21.0])], new DateTimeImmutable());
        self::assertSame(['Lantern Rock'], self::names($finder->find($lines)));
    }

    private function hill(): Peak
    {
        return InventedWorld::peakAt(1, 'Kettle Hill', [10.5, 21.0]);
    }

    private function finder(Peak ...$peaks): SummitFinder
    {
        $kept = new InMemoryPeaks();
        $kept->keep(CountryCode::fromTrusted('XW'), array_values($peaks), new DateTimeImmutable());

        return new SummitFinder($kept);
    }

    /**
     * @param list<Peak> $peaks
     * @param array{0: int, 1: float, 2: float, 3?: ?float} ...$points seconds after 8:00, latitude, longitude, height
     * @return list<SummitVisit>
     */
    private function find(array $peaks, array ...$points): array
    {
        return $this->finder(...$peaks)->find(Recording::lines(array_map(
            static fn (array $point): array => [$point[1], $point[2], self::START + $point[0], $point[3] ?? null],
            array_values($points),
        )));
    }

    /**
     * @param list<SummitVisit> $visits
     * @return list<string>
     */
    private static function names(array $visits): array
    {
        return array_map(static fn (SummitVisit $visit): string => $visit->peak->name, $visits);
    }
}
