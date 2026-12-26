<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\CountryCode;
use App\Domain\Day;
use App\Domain\DayThere;
use App\Domain\Filter;
use App\Domain\Mark;
use App\Domain\Marks;
use App\Domain\RegionBorder;
use App\Domain\RegionId;
use App\Domain\RegionReading;
use App\Domain\Regions;
use App\Domain\Seen;
use App\Domain\Source;
use App\Domain\SourceReading;
use App\Domain\SourceReadings;
use App\Domain\Visit;
use App\Domain\VisitedDay;
use App\Domain\Visits;
use App\Domain\Year;
use App\Infrastructure\InMemory\InMemoryMarks;
use App\Infrastructure\InMemory\InMemoryRegions;
use App\Infrastructure\InMemory\InMemorySourceReadings;
use App\Infrastructure\InMemory\InMemoryVisits;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresMarks;
use App\Infrastructure\Postgres\PostgresRegions;
use App\Infrastructure\Postgres\PostgresSourceReadings;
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

    /** @return iterable<string, array{Closure(): array{Regions, Visits, Marks, SourceReadings}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): array => [
            new InMemoryRegions(),
            new InMemoryVisits(),
            new InMemoryMarks(),
            new InMemorySourceReadings(),
        ]];
        yield 'PostgreSQL' => [static function (): array {
            self::$schema = PostgresSchema::create();
            $database = new Database(self::$schema->pdo);

            return [
                new PostgresRegions($database),
                new PostgresVisits($database),
                new PostgresMarks($database),
                new PostgresSourceReadings($database),
            ];
        }];
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings} $stores */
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
        self::assertNull($regions->of(RegionId::fromTrusted('relation/3')));
        self::assertSame(['relation/1', 'relation/2'], array_keys($regions->shapes($west)));

        $version = $regions->version();
        $regions->keep($west, [$north, $south], $at->modify('+30 days'));
        self::assertSame($version, $regions->version(), 'the borders are the same');
        $regions->failed($west, $at);
        self::assertCount(2, $regions->in($west), 'what was known stays');
        $regions->keep($west, [new RegionBorder($north->region, $south->outline)], $at);
        self::assertNotSame($version, $regions->version());
        self::assertSame(['XW' => 1], $regions->counts());
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings} $stores */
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
        $id = RegionId::fromTrusted('relation/1');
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

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings} $stores */
    #[DataProvider('stores')]
    public function testMarks(Closure $stores): void
    {
        [, , $marks] = $stores();
        [$west, $east] = [CountryCode::fromTrusted('XW'), CountryCode::fromTrusted('XE')];
        [$north, $south] = [RegionId::fromTrusted('relation/1'), RegionId::fromTrusted('relation/2')];

        $marks->put(Mark::been($east, null, null));
        $marks->put(Mark::been($east, null, Year::fromTrusted(2012)));
        self::assertEquals([Mark::been($east, null, Year::fromTrusted(2012))], $marks->all(), 'the last one');

        $marks->put(Mark::notBeen($west, null));
        $marks->put(Mark::notBeen($west, $south));
        $marks->put(Mark::been($west, $north, null));
        self::assertEquals([
            Mark::been($east, null, Year::fromTrusted(2012)),
            Mark::notBeen($west, $south),
            Mark::been($west, $north, null),
        ], self::marksInOrder($marks), 'in a region means in its country');

        $marks->put(Mark::notBeen($west, null));
        self::assertEquals([
            Mark::been($east, null, Year::fromTrusted(2012)),
            Mark::notBeen($west, null),
            Mark::notBeen($west, $south),
        ], self::marksInOrder($marks), 'not in a country means in no region of it');

        $marks->remove($west, $south);
        $marks->remove($west, $north);
        $marks->remove($east, null);
        self::assertEquals([Mark::notBeen($west, null)], $marks->all());
    }

    /** @param Closure(): array{Regions, Visits, Marks, SourceReadings} $stores */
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
            $region === null ? null : RegionId::fromTrusted("relation/$region"),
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

    /** @return list<Mark> by country, a country before its regions, the ones not been in first */
    private static function marksInOrder(Marks $marks): array
    {
        $all = $marks->all();
        usort($all, static fn (Mark $a, Mark $b): int => [$a->country->asString(), $a->region !== null, $a->been]
            <=> [$b->country->asString(), $b->region !== null, $b->been]);

        return $all;
    }
}
