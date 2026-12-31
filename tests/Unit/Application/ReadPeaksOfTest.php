<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\ExploredSummits;
use App\Application\ShowPeaks\Component\ReadPeaksOf;
use App\Application\ShowPeaks\Data\PeaksQuery;
use App\Domain\CountryCode;
use App\Domain\Day;
use App\Domain\Peak;
use App\Domain\Seen;
use App\Domain\Source;
use App\Domain\SummitVisit;
use App\Infrastructure\InMemory\InMemoryIgnoredPhotos;
use App\Infrastructure\InMemory\InMemoryPeaks;
use App\Infrastructure\InMemory\InMemoryVisits;
use App\Tests\Support\InventedWorld;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** A summit that is on the map twice, and photos on one of the two that do not count. */
final class ReadPeaksOfTest extends TestCase
{
    public function testTheOneThatWasReachedHidesTheOther(): void
    {
        [$hill, $twin] = self::twice();
        $photo = self::seen(Source::Photo, 'p1', $hill);

        self::assertSame(
            [['Kettle Hill / Teakogel', true]],
            self::peaksOf([$hill, $twin], [$photo, self::seen(Source::Activity, 'a1', $twin)], $hill),
        );
    }

    public function testOneTheMapHasNoMoreHidesNothing(): void
    {
        [$hill, $twin] = self::twice();

        self::assertSame(
            [['Kettle Hill / Teakogel', false]],
            self::peaksOf([$twin], [self::seen(Source::Photo, 'p1', $hill)], $hill),
        );
    }

    /** @return array{Peak, Peak} */
    private static function twice(): array
    {
        return [
            InventedWorld::peakAt(1, 'Kettle Hill', [11.5, 21.0], 437),
            InventedWorld::peakAt(4, 'Kettle Hill / Teakogel', [11.502, 21.0], 438),
        ];
    }

    private static function seen(Source $source, string $id, Peak $peak): Seen
    {
        $at = new DateTimeImmutable('2026-05-01T08:10:00Z');

        return new Seen($source, $id, $id, null, $at, Day::at($at, 0.0), [], [], [new SummitVisit($peak, $at, 5.0)]);
    }

    /**
     * @param list<Peak> $onMap
     * @param list<Seen> $seen
     * @return list<array{string, bool}> each with whether it is reached
     */
    private static function peaksOf(array $onMap, array $seen, Peak $ignored): array
    {
        [$peaks, $visits, $photos] = [new InMemoryPeaks(), new InMemoryVisits(), new InMemoryIgnoredPhotos()];
        $peaks->keep(CountryCode::fromTrusted('XW'), $onMap, new DateTimeImmutable('2026-05-10T12:00:00Z'));
        $visits->keep($seen);
        $photos->ignoreOn($ignored);
        $shown = new ReadPeaksOf($peaks, new ExploredSummits($visits, $photos))(new PeaksQuery('XW'));

        return array_map(static fn (array $one): array => [$one[0]->name, $one[1]], $shown->peaks);
    }
}
