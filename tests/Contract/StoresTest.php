<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Area;
use App\Domain\CountryCode;
use App\Domain\Day;
use App\Domain\DayThere;
use App\Domain\Filter;
use App\Domain\IgnoredPhotos;
use App\Domain\MapId;
use App\Domain\MapReading;
use App\Domain\Mark;
use App\Domain\Marks;
use App\Domain\PeakKind;
use App\Domain\Peaks;
use App\Domain\Place;
use App\Domain\PlaceId;
use App\Domain\RegionBorder;
use App\Domain\RegionReading;
use App\Domain\Regions;
use App\Domain\Seen;
use App\Domain\Source;
use App\Domain\SourceReading;
use App\Domain\SourceReadings;
use App\Domain\SourceUnavailable;
use App\Domain\SummitDay;
use App\Domain\SummitReached;
use App\Domain\SummitVisit;
use App\Domain\TownDays;
use App\Domain\TownReached;
use App\Domain\Towns;
use App\Domain\TownVisit;
use App\Domain\Trace;
use App\Domain\Visit;
use App\Domain\VisitedDay;
use App\Domain\Visits;
use App\Domain\Year;
use App\Infrastructure\InMemory\InMemoryIgnoredPhotos;
use App\Infrastructure\InMemory\InMemoryMarks;
use App\Infrastructure\InMemory\InMemoryPeaks;
use App\Infrastructure\InMemory\InMemoryRegions;
use App\Infrastructure\InMemory\InMemorySourceReadings;
use App\Infrastructure\InMemory\InMemoryTowns;
use App\Infrastructure\InMemory\InMemoryVisits;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresIgnoredPhotos;
use App\Infrastructure\Postgres\PostgresMarks;
use App\Infrastructure\Postgres\PostgresPeaks;
use App\Infrastructure\Postgres\PostgresRegions;
use App\Infrastructure\Postgres\PostgresSourceReadings;
use App\Infrastructure\Postgres\PostgresTowns;
use App\Infrastructure\Postgres\PostgresVisits;
use App\Tests\Support\InventedWorld;
use App\Tests\Support\PostgresSchema;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/** The same cases for what is kept, in memory and in PostgreSQL. */
final class StoresTest extends TestCase
{
    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): array => [
            new InMemoryRegions(),
            new InMemoryVisits(),
            new InMemoryMarks(),
            new InMemorySourceReadings(),
            new InMemoryTowns(),
            new InMemoryPeaks(),
            new InMemoryIgnoredPhotos(),
        ]];
        yield 'PostgreSQL' => [static function (): array {
            self::$schema = PostgresSchema::create();
            $database = new Database(self::$schema->pdo);

            return [
                new PostgresRegions($database),
                new PostgresVisits($database),
                new PostgresMarks($database),
                new PostgresSourceReadings($database),
                new PostgresTowns($database),
                new PostgresPeaks($database),
                new PostgresIgnoredPhotos($database),
            ];
        }];
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos} $stores */
    #[DataProvider('stores')]
    public function testRegions(Closure $stores): void
    {
        [$regions] = $stores();
        [$west, $east] = [CountryCode::fromTrusted('XW'), CountryCode::fromTrusted('XE')];
        $north = InventedWorld::region(1, 'North', InventedWorld::box(11.0, 12.0, 20.0, 22.0));
        $south = InventedWorld::region(2, 'South', InventedWorld::box(10.0, 11.0, 20.0, 22.0));
        $at = new SafeDateTimeImmutable('2026-05-10T12:00:00.123456Z');
        self::assertSame('', $regions->version());

        $regions->want([$west, $east]);
        $regions->want([$west]);
        self::assertEquals([new RegionReading($west), new RegionReading($east)], $regions->readings());
        self::assertSame([], $regions->counts());

        $regions->keep($west, [$south, $north], $at);
        $regions->failed($east, $at);
        self::assertEquals(
            [new RegionReading($west, $at), new RegionReading($east, null, $at)],
            $regions->readings(),
        );
        self::assertSame(['XW' => 2], $regions->counts());
        self::assertEquals([$north->region, $south->region], $regions->in($west), 'by name');
        self::assertEquals([$north, $south], $regions->borders($west));
        self::assertEquals($south->region, $regions->of($south->region->id));
        self::assertNull($regions->of(PlaceId::fromTrusted('relation/3')));
        self::assertSame(['relation/1', 'relation/2'], array_keys($regions->shapesIn($west)));
        self::assertSame(
            ['relation/2' => $regions->shapesIn($west)['relation/2']],
            $regions->shapes([PlaceId::fromTrusted('relation/2'), PlaceId::fromTrusted('relation/3')]),
        );
        self::assertSame([], $regions->shapes([]));

        $version = $regions->version();
        $regions->keep($west, [$north, $south], $at->modify('+30 days'));
        self::assertSame($version, $regions->version(), 'the borders are the same');
        $regions->failed($west, $at);
        self::assertCount(2, $regions->in($west), 'what was known stays');
        $regions->keep($west, [new RegionBorder($north->region, $south->outline)], $at);
        self::assertNotSame($version, $regions->version());
        self::assertSame(['XW' => 1], $regions->counts());
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos} $stores */
    #[DataProvider('stores')]
    public function testVisits(Closure $stores): void
    {
        [, $visits] = $stores();
        [$north, $south, $east] = [self::visit('XW', 1), self::visit('XW', 2), self::visit('XE')];
        self::assertNull($visits->firstDay());
        $visits->keep([]);
        $visits->keep([
            self::seen(Source::Photo, 'p2', '2026-05-01 10:00', null, $north),
            self::seen(Source::Photo, 'p1', '2026-05-01 09:00', null, $north),
            self::seen(Source::Activity, 'a1', '2026-05-01 08:00', 'cycling', $north, $south),
            self::seen(Source::Activity, 'a2', '2026-05-02 08:00', 'hiking', $east),
            self::seen(Source::Activity, 'a3', '2026-04-01 08:00', 'sailing'),
        ]);

        self::assertEquals([
            self::day('XE', null, '2026-05-02', ['a2'], 0),
            self::day('XW', 1, '2026-05-01', ['a1'], 2),
            self::day('XW', 2, '2026-05-01', ['a1'], 0),
        ], self::sorted($visits->days(Filter::everything())));
        self::assertEquals(
            [self::day('XE', null, '2026-05-02', ['a2'], 0)],
            $visits->days(Filter::everything(), CountryCode::fromTrusted('XE')),
        );
        self::assertSame(['cycling' => 1, 'hiking' => 1], $visits->sports());
        self::assertSame('2026-05-01', $visits->firstDay()?->asString());
        self::assertEquals(['a2' => [$east]], $visits->of(Source::Activity, ['a2', 'a3', 'p1', 'unknown']));
        self::assertEqualsCanonicalizing([$north, $south], $visits->of(Source::Activity, ['a1'])['a1'] ?? []);
        self::assertEquals(['p1' => [$north]], $visits->of(Source::Photo, ['p1', 'a2']));
        self::assertSame([], $visits->of(Source::Photo, []));

        $filters = [
            [Filter::from(Source::Photo, [], null, null), ['2026-05-01 1']],
            [Filter::from(null, ['hiking', 'sailing'], null, null), ['2026-05-02 -']],
            [Filter::from(null, [], '2026-05-02', null), ['2026-05-02 -']],
            [Filter::from(null, [], '2026-04-01', '2026-05-01'), ['2026-05-01 1', '2026-05-01 2']],
        ];
        foreach ($filters as [$filter, $expected]) {
            self::assertInstanceOf(Filter::class, $filter);
            self::assertSame($expected, array_map(static fn (VisitedDay $day): string => $day->day->asString() . ' '
                . substr($day->region?->asString() ?? '-', -1), self::sorted($visits->days($filter))));
        }

        // looked up again, in other borders
        $visits->keep([self::seen(Source::Activity, 'a1', '2026-05-03 08:00', 'running', $north)]);
        $id = PlaceId::fromTrusted('relation/1');
        $last = new DayThere(Day::fromTrusted('2026-05-03'), ['a1'], []);
        $first = new DayThere(Day::fromTrusted('2026-05-01'), [], ['p1', 'p2']);
        self::assertEquals([$last, $first], $visits->daysIn($id, Filter::everything(), 9, 0));
        self::assertEquals([$first], $visits->daysIn($id, Filter::everything(), 1, 1));

        self::assertSame(['p1' => 'as p1', 'p2' => 'as p2'], self::sortedByKey($visits->fingerprints(Source::Photo)));
        $visits->forget(Source::Photo, ['p1', 'a1']);
        $visits->forget(Source::Activity, []);
        self::assertSame(['p2' => 'as p2'], $visits->fingerprints(Source::Photo));
        self::assertCount(3, $visits->fingerprints(Source::Activity));
        self::assertSame(1, self::sorted($visits->days(Filter::everything()))[1]->photos);
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos} $stores */
    #[DataProvider('stores')]
    public function testVisitsForTheSite(Closure $stores): void
    {
        [, $visits, , , , $peaks] = $stores();
        $hill = InventedWorld::peakAt(1, 'Kettle Hill', [11.5, 21.0], 437);
        $peaks->keep(CountryCode::fromTrusted('XW'), [$hill], new SafeDateTimeImmutable('2026-05-01T08:00:00Z'));
        $place = new Place(
            CountryCode::fromTrusted('XW'),
            PlaceId::fromTrusted('relation/1'),
            PlaceId::fromTrusted('relation/11'),
        );
        $seen = static function (Source $source, string $id, string $at) use ($hill, $place): Seen {
            $time = new SafeDateTimeImmutable("{$at}Z");

            return new Seen(
                $source,
                $id,
                $id,
                null,
                $time,
                Day::at($time, 0.0),
                [self::visit('XW', 1)],
                [new TownVisit($place, $time, $time)],
                [new SummitVisit($hill, $time, 1.0)],
            );
        };
        // each takes an hour
        $activity = static fn (string $id, string $at, bool $isOffSite = false, bool $ended = true): Trace => new Trace(
            Source::Activity,
            $id,
            new SafeDateTimeImmutable("{$at}Z"),
            null,
            [],
            '',
            $ended ? new SafeDateTimeImmutable("{$at}Z")->modify('+1 hour') : null,
            $isOffSite,
        );
        $visits->keep([
            $seen(Source::Activity, 'a1', '2026-05-01 08:00'),
            $seen(Source::Activity, 'a2', '2026-05-02 08:00'),
            $seen(Source::Activity, 'a3', '2026-05-03 08:00'),
            $seen(Source::Activity, 'gone', '2026-05-01 08:00'),
            $seen(Source::Photo, 'before', '2026-05-02 07:59:59'),
            $seen(Source::Photo, 'at its start', '2026-05-02 08:00'),
            $seen(Source::Photo, 'at its end', '2026-05-02 09:00'),
            $seen(Source::Photo, 'after', '2026-05-02 09:00:01'),
            $seen(Source::Photo, 'later', '2026-05-03 09:00'),
        ]);
        $shown = static function (string $until) use ($visits): array {
            $filter = Filter::forSite(new SafeDateTimeImmutable("{$until}Z"));
            $photos = array_sum(array_map(static fn (VisitedDay $day): int => $day->photos, $visits->days($filter)));
            $ofTowns = $visits->towns($filter)[0] ?? null;
            $onSummit = [];
            foreach ($visits->summitDays($filter) as $day) {
                $onSummit = [...$onSummit, ...$day->day->activities, ...$day->day->photos];
            }
            sort($onSummit);
            $activities = array_merge(...array_map(
                static fn (VisitedDay $day): array => $day->activities,
                $visits->days($filter),
            ));
            self::assertSame([count($activities), $photos], [$ofTowns->activities ?? 0, $ofTowns->photos ?? 0]);
            self::assertCount(count($activities) + $photos, $onSummit);

            return $onSummit;
        };
        $photos = ['after', 'at its end', 'at its start', 'before'];
        self::assertSame($photos, $shown('2026-05-03 08:59'), 'no activity while none was named');

        $visits->noteActivities([$activity('a1', '2026-05-01 08:00'), $activity('a2', '2026-05-02 08:00')]);
        $visits->noteActivities([
            $activity('a1', '2026-05-01 08:00'),
            $activity('a2', '2026-05-02 08:00'),
            $activity('a3', '2026-05-03 08:00'),
        ]);
        self::assertSame(['a1', 'a2', ...$photos], $shown('2026-05-03 08:59:59'), 'one that goes on is not over');
        self::assertSame(['a1', 'a2', 'a3', ...$photos, 'later'], $shown('2026-05-03 09:00'));
        self::assertSame(['a1', 'before'], $shown('2026-05-02 08:59:59'), 'a photo waits for the activity around it');
        $none = $visits->siteVersion();

        $visits->noteActivities([
            $activity('a1', '2026-05-01 08:00'),
            $activity('a2', '2026-05-02 08:00', true),
            $activity('a3', '2026-05-03 08:00'),
        ]);
        self::assertSame(['a1', 'a3', 'after', 'before', 'later'], $shown('2026-05-03 09:00'));
        self::assertCount(3, $visits->days(Filter::everything()), 'in the hub all of it counts');
        $one = $visits->siteVersion();
        self::assertNotSame($none, $one);

        $visits->noteActivities([
            $activity('a1', '2026-05-01 07:00'),
            $activity('a2', '2026-05-02 08:00', true),
            $activity('a3', '2026-05-03 08:00'),
            $activity('a4', '2026-05-04 08:00'),
        ]);
        self::assertSame($one, $visits->siteVersion(), 'the same is kept off');
        $visits->noteActivities([$activity('a1', '2026-05-01 07:00'), $activity('a2', '2026-05-02 08:00', true)]);
        self::assertNotSame($one, $visits->siteVersion(), 'one is gone');
        $one = $visits->siteVersion();
        self::assertSame(['a1', 'after', 'before', 'later'], $shown('2026-05-03 09:00'), 'one that is gone');
        $visits->noteActivities([$activity('a2', '2026-05-02 07:30', true)]);
        self::assertNotSame($one, $visits->siteVersion(), 'it was at another time');
        self::assertSame(['after', 'at its end', 'later'], $shown('2026-05-03 09:00'));

        $visits->noteActivities([
            $activity('a1', '2026-05-01 08:00'),
            $activity('a2', '2026-05-02 08:00', ended: false),
        ]);
        self::assertSame(['a1', 'before'], $shown('2026-05-04 09:00'), 'its end is not known: nothing of it is over');
        $goesOn = $visits->siteVersion();
        self::assertNotContains($goesOn, [$none, $one], 'once its end is known the version is another one');
        $visits->noteActivities([
            $activity('a1', '2026-05-01 08:00', ended: false),
            $activity('a2', '2026-05-02 08:00'),
        ]);
        self::assertNotSame($goesOn, $visits->siteVersion(), 'as many, but another one');
        $visits->noteActivities([$activity('a2', '2026-05-02 08:00', true, ended: false)]);
        self::assertSame(['before'], $shown('2026-05-04 09:00'), 'kept off: no photo counts from its start on');
        self::assertNotContains($visits->siteVersion(), [$goesOn, $one]);

        $ride = $activity('a1', '2026-05-01 08:00');
        $visits->noteActivities([$ride]);
        self::assertContains('a1', $shown('2026-05-04 09:00'));
        $real = $visits->siteVersion();
        $visits->noteActivities([
            new Trace(Source::Activity, 'a1', $ride->at, 'virtual_ride', [], '', $ride->endedAt),
        ]);
        self::assertNotContains('a1', $shown('2026-05-04 09:00'), 'virtual, though not looked up again yet');
        self::assertNotSame($real, $visits->siteVersion());
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos} $stores */
    #[DataProvider('stores')]
    public function testWhatMayHaveToLeaveTheSite(Closure $stores): void
    {
        [, $visits] = $stores();
        $last = '';
        $isAnother = static function () use ($visits, &$last): bool {
            [$before, $last] = [$last, $visits->siteVersion()];

            return $before !== $last;
        };
        $a1 = self::seen(Source::Activity, 'a1', '2026-05-01 08:00', 'cycling', self::visit('XW', 1));
        $p1 = self::seen(Source::Photo, 'p1', '2026-05-01 08:30', null, self::visit('XW', 1));
        self::assertTrue($isAnother());

        $visits->keep([$a1, $p1]);
        $visits->forget(Source::Photo, ['a1', 'p2']);
        self::assertFalse($isAnother(), 'nothing known is another one, or gone');

        $visits->keep([self::seen(Source::Activity, 'a1', '2026-05-01 08:00', 'virtual_ride')]);
        self::assertTrue($isAnother(), 'it was virtual');
        $visits->forget(Source::Photo, ['p1']);
        self::assertTrue($isAnother(), 'a photo is gone');

        $at = new SafeDateTimeImmutable('2026-05-01T08:00:00Z');
        $listed = new Trace(Source::Activity, 'a1', $at, 'cycling', [], '', $at->modify('+1 hour'));
        $visits->noteActivities([$listed]);
        $visits->keepOffSite('a2');
        self::assertFalse($isAnother(), 'nobody knows a2');
        $visits->keepOffSite('a1');
        self::assertTrue($isAnother());
        $visits->keepOffSite('a1');
        $visits->noteActivities([$listed->offSite()]);
        self::assertFalse($isAnother(), 'as it was told');
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos} $stores */
    #[DataProvider('stores')]
    public function testMarks(Closure $stores): void
    {
        [, , $marks] = $stores();
        [$west, $east] = [CountryCode::fromTrusted('XW'), CountryCode::fromTrusted('XE')];
        [$north, $south] = [PlaceId::fromTrusted('relation/1'), PlaceId::fromTrusted('relation/2')];

        [$inWest, $inEast] = [new Place($west), new Place($east)];
        [$inNorth, $inSouth] = [new Place($west, $north), new Place($west, $south)];
        $inNorthtown = new Place($west, $north, PlaceId::fromTrusted('relation/11'));

        $marks->put(Mark::been($inEast, null));
        $marks->put(Mark::been($inEast, Year::fromTrusted(2012)));
        self::assertEquals([Mark::been($inEast, Year::fromTrusted(2012))], $marks->all(), 'the last one');
        $marks->remove($inEast);

        $marks->put(Mark::notBeen($inWest));
        $marks->put(Mark::notBeen($inSouth));
        $marks->put(Mark::been($inNorth, null));
        self::assertEquals([Mark::been($inNorth, null), Mark::notBeen($inSouth)], self::sortedMarks($marks));

        $marks->put(Mark::notBeen($inNorthtown));
        self::assertCount(3, $marks->all(), 'not in a town says nothing of its region');
        $marks->put(Mark::notBeen($inNorth));
        $marks->put(Mark::been($inNorthtown, null));
        self::assertEquals(
            [Mark::been($inNorthtown, null), Mark::notBeen($inSouth)],
            self::sortedMarks($marks),
            'in a town means in its region',
        );

        $marks->put(Mark::notBeen($inWest));
        self::assertEquals(
            [Mark::notBeen($inWest), Mark::notBeen($inSouth)],
            self::sortedMarks($marks),
            'not in a country means in no place of it',
        );

        $marks->put(Mark::notBeen($inNorthtown));
        $marks->remove($inSouth);
        $marks->remove($inNorth);
        $marks->remove(new Place($west, $south, PlaceId::fromTrusted('relation/11')));
        self::assertEquals([Mark::notBeen($inWest)], $marks->all(), 'a town that moved to another region is the same');
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos} $stores */
    #[DataProvider('stores')]
    public function testTowns(Closure $stores): void
    {
        [$regions, , , , $towns] = $stores();
        $west = CountryCode::fromTrusted('XW');
        $north = InventedWorld::region(1, 'North', InventedWorld::box(11.0, 12.0, 20.0, 22.0));
        $city = InventedWorld::region(2, 'Citytown', InventedWorld::box(10.0, 11.0, 20.0, 22.0));
        $at = new SafeDateTimeImmutable('2026-05-10T12:00:00.123456Z');
        $regions->keep($west, [$north, $city], $at);
        $northtown = InventedWorld::town(
            11,
            $north->region,
            'Northtown',
            [11.5, 21.0],
            InventedWorld::box(11.4, 11.6, 20.9, 21.1),
        );
        $hill = InventedWorld::town(15, $north->region, 'Hill', null, InventedWorld::box(11.1, 11.2, 20.1, 20.2));
        $citytown = InventedWorld::town(2, $city->region, 'Citytown', null, $city->outline);
        self::assertSame(['', [], []], [$towns->version(), $towns->counts(), $towns->readings()]);

        $towns->failed($west, $at);
        self::assertEquals([new MapReading($west, null, $at)], $towns->readings());
        self::assertSame(['', []], [$towns->version(), $towns->counts()]);

        self::assertSame(3, $towns->keep($west, [$northtown, $hill, $citytown], $at));
        self::assertEquals([new MapReading($west, $at)], $towns->readings());
        $counts = $towns->counts()['XW'] ?? [];
        ksort($counts);
        self::assertSame(['relation/1' => 2, 'relation/2' => 1], $counts);
        self::assertEquals([$hill->town, $northtown->town], $towns->in($north->region->id), 'by name');
        self::assertEquals([$citytown->town, $northtown->town], $towns->of([
            $northtown->town->id,
            $citytown->town->id,
            PlaceId::fromTrusted('relation/404'),
        ]));
        self::assertSame(['relation/2' => true], $towns->cities());
        self::assertEquals([$northtown], $towns->near(new Area(11.5, 11.55, 21.05, 21.3)));
        self::assertEquals([], $towns->near(new Area(11.7, 11.8, 21.05, 21.3)));
        self::assertSame(['relation/15' => $hill->outline->encoded()], $towns->shapes([$hill->town->id]));

        $version = $towns->version();
        $towns->keep($west, [$citytown, $northtown, $hill], $at->modify('+30 days'));
        self::assertSame($version, $towns->version(), 'the towns are the same');
        $towns->failed($west, $at);
        self::assertSame($version, $towns->version(), 'what was known stays');
        try {
            $towns->keep($west, (static function () use ($hill): iterable {
                yield $hill;
                throw new SourceUnavailable('Broken off');
            })(), $at);
            self::fail('A list that breaks off was kept');
        } catch (SourceUnavailable) {
            self::assertSame($version, $towns->version());
        }
        $towns->keep($west, [$northtown], $at);
        self::assertNotSame($version, $towns->version());
        self::assertSame(['XW' => ['relation/1' => 1]], $towns->counts());
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos} $stores */
    #[DataProvider('stores')]
    public function testVisitsOfTowns(Closure $stores): void
    {
        [, $visits] = $stores();
        $seen = static fn (Source $source, string $id, string $at, TownVisit ...$towns): Seen => new Seen(
            $source,
            $id,
            $id,
            $source === Source::Photo ? null : 'cycling',
            new SafeDateTimeImmutable("{$at}Z"),
            Day::fromTrusted(substr($at, 0, 10)),
            [self::visit('XW', 1)],
            array_values($towns),
        );
        $place = new Place(
            CountryCode::fromTrusted('XW'),
            PlaceId::fromTrusted('relation/1'),
            PlaceId::fromTrusted('relation/11'),
        );
        $at = new SafeDateTimeImmutable('2026-05-01T08:10:00Z');
        [$reached, $passed] = [new TownVisit($place, $at, $at->modify('+1 minute')), new TownVisit($place, $at, null)];
        $visits->keep([
            $seen(Source::Activity, 'a1', '2026-05-01 08:00', $passed),
            $seen(Source::Activity, 'a2', '2026-05-02 08:00', $reached),
            $seen(Source::Photo, 'p1', '2026-05-02 09:00', $reached),
            $seen(Source::Photo, 'p2', '2026-05-04 09:00', $reached),
            $seen(Source::Photo, 'p3', '2026-05-05 09:00'),
        ]);
        $id = PlaceId::fromTrusted('relation/11');
        $day = static fn (string $day, array $activities, array $photos): array => [$day, $activities, $photos];
        $shown = static function (DayThere ...$days) use ($day): array {
            return array_map(
                static fn (DayThere $one): array => $day($one->day->asString(), $one->activities, $one->photos),
                $days,
            );
        };

        $towns = $visits->towns(Filter::everything());
        usort($towns, static fn (TownDays $a, TownDays $b): int => $b->reached <=> $a->reached);
        [$first, $second, $last] = array_map(Day::fromTrusted(...), ['2026-05-01', '2026-05-02', '2026-05-04']);
        self::assertEquals([
            new TownDays($place, true, 2, 1, 2, $second, $last),
            new TownDays($place, false, 1, 1, 0, $first, $first),
        ], $towns);
        self::assertSame([], $visits->towns(Filter::everything(), CountryCode::fromTrusted('XE')));
        $photos = Filter::from(Source::Photo, [], null, '2026-05-03');
        self::assertInstanceOf(Filter::class, $photos);
        self::assertEquals([new TownDays($place, true, 1, 0, 1, $second, $second)], $visits->towns($photos));

        self::assertSame(
            [$day('2026-05-04', [], ['p2']), $day('2026-05-02', ['a2'], ['p1'])],
            $shown(...$visits->daysInTown($id, true, Filter::everything(), 9, 0)),
        );
        self::assertSame(
            [$day('2026-05-02', ['a2'], ['p1'])],
            $shown(...$visits->daysInTown($id, true, Filter::everything(), 1, 1)),
        );
        self::assertSame(
            [$day('2026-05-01', ['a1'], [])],
            $shown(...$visits->daysInTown($id, false, Filter::everything(), 9, 0)),
        );

        // both in the same minute, so neither is before the other
        $visits->keep([$seen(Source::Activity, 'a1', '2026-05-01 08:00', $reached)]);
        $other = new TownVisit(
            new Place($place->country, $place->region, PlaceId::fromTrusted('relation/12')),
            $at->modify('-5 minutes'),
            $at->modify('+9 minutes'),
        );
        $visits->keep([$seen(Source::Activity, 'a3', '2026-05-06 08:00', new TownVisit(
            $place,
            $at->modify('+5 days'),
            $at->modify('+5 days'),
        ), $other)]);
        $visits->keep([$seen(Source::Activity, 'a4', '2026-05-07 08:00', $passed)]);
        $town = static fn (string $id, string $time, bool $isFirst): TownReached => new TownReached(
            PlaceId::fromTrusted($id),
            new SafeDateTimeImmutable("{$time}Z"),
            $isFirst,
        );
        $known = [
            'a1' => [$town('relation/11', '2026-05-01 08:11', true)],
            'a2' => [$town('relation/11', '2026-05-01 08:11', true)],
            'a3' => [
                $town('relation/12', '2026-05-01 08:19', true),
                $town('relation/11', '2026-05-06 08:10', false),
            ],
            'a4' => [],
        ];
        self::assertEquals($known, $visits->reached(null));
        self::assertEquals(['a4' => [], 'a2' => $known['a2']], $visits->reached(['a4', 'a2', 'p1', 'a9']));
        self::assertSame([], $visits->reached([]));
        $visits->forget(Source::Activity, ['a3', 'a4']);

        $visits->keep([$seen(Source::Activity, 'a1', '2026-05-01 08:00')]);
        $visits->forget(Source::Photo, ['p1', 'p2']);
        self::assertEquals(
            [new TownDays($place, true, 1, 1, 0, $second, $second)],
            $visits->towns(Filter::everything()),
        );
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos} $stores */
    #[DataProvider('stores')]
    public function testPeaks(Closure $stores): void
    {
        [, , , , , $peaks] = $stores();
        [$west, $east] = [CountryCode::fromTrusted('XW'), CountryCode::fromTrusted('XE')];
        $at = new SafeDateTimeImmutable('2026-05-10T12:00:00.123456Z');
        $hill = InventedWorld::peakAt(1, 'Kettle Hill', [11.5, 21.0], 437);
        $gap = InventedWorld::peakAt(2, 'Low Gap', [10.5, 21.0], kind: PeakKind::Pass);
        $border = InventedWorld::peakAt(3, 'Border Rock', [11.0, 22.0], 0);
        $everywhere = new Area(10.0, 12.0, 20.0, 24.0);
        self::assertSame(['', [], [], []], [
            $peaks->version(),
            $peaks->readings(),
            $peaks->near($everywhere),
            $peaks->gone(),
        ]);

        $peaks->failed($west, $at);
        self::assertEquals([new MapReading($west, null, $at)], $peaks->readings());
        self::assertSame(['', 0], [$peaks->version(), $peaks->countOf($west)]);

        $peaks->keep($west, [$border, $gap, $hill], $at);
        self::assertEquals([new MapReading($west, $at)], $peaks->readings());
        self::assertSame([3, 0], [$peaks->countOf($west), $peaks->countOf($east)]);
        self::assertEquals([[$hill, $gap, $border], []], [$peaks->in($west), $peaks->in($east)]);
        self::assertEquals([$hill, $gap, $border], $peaks->near($everywhere), 'by id');
        self::assertEquals([$hill], $peaks->near(new Area(11.5, 11.6, 20.9, 21.0)), 'on its edge');
        self::assertSame([], $peaks->near(new Area(11.6, 11.7, 20.9, 21.0)));

        $version = $peaks->version();
        $peaks->keep($west, [$hill, $gap, $border], $at->modify('+30 days'));
        self::assertSame($version, $peaks->version(), 'the peaks are the same');
        $peaks->failed($west, $at);
        self::assertEquals([new MapReading($west, $at->modify('+30 days'), $at)], $peaks->readings());
        self::assertSame($version, $peaks->version(), 'what was known stays');

        // one on the border is gone only when no country has it any more
        $peaks->keep($east, [$border], $at);
        self::assertSame([3, 1], [$peaks->countOf($west), $peaks->countOf($east)]);
        self::assertEquals([$border], $peaks->in($east));
        $renamed = InventedWorld::peakAt(1, 'Kettle Hill / Teakogel', [11.5, 21.0], 438);
        $peaks->keep($west, [$renamed], $at);
        self::assertNotSame($version, $peaks->version());
        self::assertEquals([$renamed, $border], $peaks->near($everywhere));
        self::assertEquals([$gap->id], $peaks->gone());
        self::assertSame(1, $peaks->countOf($west));

        $peaks->keep($west, [$renamed, $gap], $at);
        self::assertSame([], $peaks->gone(), 'it is back');
        self::assertEquals([$renamed, $gap, $border], $peaks->near($everywhere));
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos} $stores */
    #[DataProvider('stores')]
    public function testVisitsToPeaks(Closure $stores): void
    {
        [, $visits, , , , $peaks] = $stores();
        $hill = InventedWorld::peakAt(1, 'Kettle Hill', [11.5, 21.0], 437);
        $gap = InventedWorld::peakAt(2, 'Low Gap', [10.5, 21.0], kind: PeakKind::Pass);
        $west = CountryCode::fromTrusted('XW');
        $at = new SafeDateTimeImmutable('2026-05-01T08:10:00Z');
        $peaks->keep($west, [$hill, $gap], $at);
        $toHill = new SummitVisit($hill, $at->modify('+1 hour'), 12.5);
        $toGap = new SummitVisit($gap, $at, 70.0);
        $seen = static fn (Source $source, string $id, SummitVisit ...$summits): Seen => new Seen(
            $source,
            $id,
            $id,
            $source === Source::Photo ? null : 'hiking',
            $at,
            Day::fromTrusted('2026-05-01'),
            [self::visit('XW', 1)],
            [],
            array_values($summits),
        );
        $visits->keep([
            $seen(Source::Activity, 'a1', $toGap, $toHill),
            $seen(Source::Activity, 'a2', $toGap),
            $seen(Source::Activity, 'a3'),
            $seen(Source::Photo, 'p1', $toHill),
        ]);
        $both = [$hill->id, $gap->id];

        self::assertEquals(['a1' => [$toGap, $toHill], 'a2' => [$toGap]], $visits->toPeaks(Source::Activity, $both));
        self::assertEquals(['a1' => [$toHill]], $visits->toPeaks(Source::Activity, [$hill->id]));
        self::assertEquals(['p1' => [$toHill]], $visits->toPeaks(Source::Photo, $both));
        self::assertSame([], $visits->toPeaks(Source::Activity, []));
        self::assertSame([], $visits->toPeaks(Source::Activity, [MapId::fromTrusted('node/404')]));

        $reached = static fn (string $activity, SummitVisit $visit, bool $isFirst): SummitReached => new SummitReached(
            $activity,
            $visit->peak,
            $visit->reachedAt,
            $visit->meters,
            $isFirst,
        );
        $laterAtGap = new SummitVisit($gap, $at->modify('+1 day'), 1.0);
        $visits->keep([$seen(Source::Activity, 'a4', $laterAtGap)]);
        $known = [
            // both at the same moment, so neither is before the other
            'a1' => [$reached('a1', $toGap, true), $reached('a1', $toHill, true)],
            'a2' => [$reached('a2', $toGap, true)],
            'a3' => [],
            'a4' => [$reached('a4', $laterAtGap, false)],
        ];
        self::assertEquals($known, $visits->summitsReached(null));
        self::assertEquals(
            ['a3' => [], 'a4' => $known['a4']],
            $visits->summitsReached(['a4', 'a3', 'p1', 'a9']),
        );
        self::assertSame([], $visits->summitsReached([]));
        $visits->forget(Source::Activity, ['a4']);

        $peaks->keep($west, [$gap], $at);
        self::assertEquals(['a1' => [$toHill]], $visits->toPeaks(Source::Activity, $peaks->gone()), 'it stays');

        $visits->keep([$seen(Source::Activity, 'a1', $toGap)]);
        $visits->forget(Source::Activity, ['a2']);
        $visits->forget(Source::Photo, ['p1']);
        self::assertEquals(['a1' => [$toGap]], $visits->toPeaks(Source::Activity, $both));
        self::assertSame([], $visits->toPeaks(Source::Photo, $both));
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos} $stores */
    #[DataProvider('stores')]
    public function testDaysOnSummits(Closure $stores): void
    {
        [, $visits, , , , $peaks] = $stores();
        $hill = InventedWorld::peakAt(1, 'Kettle Hill', [11.5, 21.0], 437);
        $gap = InventedWorld::peakAt(2, 'Low Gap', [10.5, 21.0], kind: PeakKind::Pass);
        $morning = new SafeDateTimeImmutable('2026-05-01T08:10:00.123456Z');
        $peaks->keep(CountryCode::fromTrusted('XW'), [$hill, $gap], $morning);
        $seen = static fn (Source $source, string $id, SafeDateTimeImmutable $at, SummitVisit ...$to): Seen => new Seen(
            $source,
            $id,
            $id,
            $source === Source::Photo ? null : 'hiking',
            $at,
            Day::at($at, 0.0),
            [self::visit('XW', 1)],
            [],
            array_values($to),
        );
        [$noon, $nextDay] = [$morning->modify('+4 hours'), $morning->modify('+1 day')];
        self::assertSame([], $visits->summitDays(Filter::everything()));

        $visits->keep([
            $seen(Source::Photo, 'p2', $noon, new SummitVisit($hill, $noon, 3.0)),
            $seen(Source::Activity, 'a1', $morning, new SummitVisit($hill, $noon->modify('-1 hour'), 1.0)),
            $seen(Source::Photo, 'p1', $morning, new SummitVisit($hill, $morning, 60.0)),
            $seen(Source::Photo, 'p3', $nextDay, new SummitVisit($hill, $nextDay, 3.0)),
            $seen(Source::Activity, 'a2', $nextDay, new SummitVisit($gap, $nextDay, 70.0)),
            $seen(Source::Activity, 'a3', $nextDay),
        ]);
        $days = $visits->summitDays(Filter::everything());
        usort($days, static fn (SummitDay $a, SummitDay $b): int
            => [$a->day->day->asString(), $a->peak->name] <=> [$b->day->day->asString(), $b->peak->name]);
        self::assertEquals([
            new SummitDay($hill, new DayThere(Day::fromTrusted('2026-05-01'), ['a1'], ['p1', 'p2']), $morning),
            new SummitDay($hill, new DayThere(Day::fromTrusted('2026-05-02'), [], ['p3']), $nextDay),
            new SummitDay($gap, new DayThere(Day::fromTrusted('2026-05-02'), ['a2'], []), $nextDay),
        ], $days);
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos} $stores */
    #[DataProvider('stores')]
    public function testIgnoredPhotos(Closure $stores): void
    {
        [, , , , , $peaks, $ignored] = $stores();
        $hill = InventedWorld::peakAt(1, 'Kettle Hill', [11.5, 21.0], 437);
        $gap = InventedWorld::peakAt(2, 'Low Gap', [10.5, 21.0], kind: PeakKind::Pass);
        $west = CountryCode::fromTrusted('XW');
        $at = new SafeDateTimeImmutable('2026-05-10T12:00:00Z');
        $peaks->keep($west, [$hill, $gap], $at);
        self::assertSame([], $ignored->summits());

        $ignored->ignoreOn($gap);
        $ignored->ignoreOn($hill);
        $ignored->ignoreOn($hill);
        self::assertEquals([$hill, $gap], $ignored->summits());

        $ignored->countOn($hill);
        $ignored->countOn($hill);
        $peaks->keep($west, [$hill], $at);
        self::assertEquals([$gap], $ignored->summits(), 'also when the map has it no more');
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings, Towns, Peaks, IgnoredPhotos} $stores */
    #[DataProvider('stores')]
    public function testSourceReadings(Closure $stores): void
    {
        [, , , $readings] = $stores();
        $at = new SafeDateTimeImmutable('2026-05-10T12:00:00Z');
        self::assertEquals(new SourceReading(Source::Photo), $readings->of(Source::Photo));

        $done = new SourceReading(Source::Photo)->done($at, 'borders', 'version');
        $readings->keep($done);
        self::assertEquals($done, $readings->of(Source::Photo));

        $failed = $done->failed($at->modify('+1 hour'), 'No answer');
        $readings->keep($failed);
        self::assertEquals($failed, $readings->of(Source::Photo));
        self::assertEquals(new SourceReading(Source::Activity), $readings->of(Source::Activity));
    }

    private static function visit(string $country, ?int $region = null): Visit
    {
        return new Visit(
            CountryCode::fromTrusted($country),
            $region === null ? null : PlaceId::fromTrusted("relation/$region"),
        );
    }

    private static function seen(Source $source, string $id, string $at, ?string $sport, Visit ...$visits): Seen
    {
        $time = new SafeDateTimeImmutable("{$at}Z");

        return new Seen($source, $id, "as $id", $sport, $time, Day::at($time, 0.0), array_values($visits));
    }

    /** @param list<string> $activities */
    private static function day(string $country, ?int $region, string $day, array $activities, int $photos): VisitedDay
    {
        $visit = self::visit($country, $region);

        return new VisitedDay($visit->country, $visit->region, Day::fromTrusted($day), $activities, $photos);
    }

    /**
     * @param list<VisitedDay> $days
     * @return list<VisitedDay>
     */
    private static function sorted(array $days): array
    {
        $key = static fn (VisitedDay $day): string => $day->country->asString() . ($day->region?->asString() ?? '')
            . $day->day->asString();
        usort($days, static fn (VisitedDay $a, VisitedDay $b): int => $key($a) <=> $key($b));

        return $days;
    }

    /**
     * @param array<string, string> $values
     * @return array<string, string>
     */
    private static function sortedByKey(array $values): array
    {
        ksort($values);

        return $values;
    }

    /** @return list<Mark> by place */
    private static function sortedMarks(Marks $marks): array
    {
        $all = $marks->all();
        usort($all, static fn (Mark $a, Mark $b): int => $a->place->id()?->asString() <=> $b->place->id()?->asString());

        return $all;
    }
}
