<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\SiteArea;
use App\Domain\SiteMap;
use App\Domain\SitePlaces;
use App\Domain\SiteState;
use App\Domain\SiteSummit;
use App\Infrastructure\InMemory\InMemorySiteMap;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresSiteMap;
use App\Tests\Support\PostgresSchema;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;

use function Safe\json_decode;

/** The same cases for the copy of the places for the owner's site, in memory and in PostgreSQL. */
final class SiteMapTest extends TestCase
{
    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): SiteMap}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): SiteMap => new InMemorySiteMap()];
        yield 'PostgreSQL' => [static function (): SiteMap {
            self::$schema = PostgresSchema::create();

            return new PostgresSiteMap(new Database(self::$schema->pdo));
        }];
    }

    /** @param Closure(): SiteMap $store */
    #[DataProvider('stores')]
    public function testThereOnlyWhileShown(Closure $store): void
    {
        $site = $store();
        $places = self::places();
        $at = new DateTimeImmutable('2026-05-10T12:00:00.123456Z');
        self::assertSame([null, null], [$site->state(), $site->places()], 'off at first');
        $site->keep($places, 'said', $at);
        $site->hide();
        self::assertSame([null, null], [$site->state(), $site->places()], 'nothing is kept while it is off');

        $site->show();
        self::assertEquals(new SiteState(), $site->state());
        self::assertNull($site->places(), 'not made yet');
        $site->keep($places, 'said', $at);
        $site->show();
        self::assertEquals(new SiteState($at, 'said', 2, 1, 2), $site->state());
        self::assertEquals($places, $site->places());

        $fewer = new SitePlaces([$places->countries[0]], [], [], []);
        $site->keep($fewer, 'said more', $at->modify('+1 day'));
        self::assertEquals(new SiteState($at->modify('+1 day'), 'said more', 1), $site->state());
        self::assertEquals($fewer, $site->places());

        $site->hide();
        self::assertSame([null, null], [$site->state(), $site->places()]);
        $site->show();
        self::assertNull($site->places(), 'those from before do not come back');
    }

    /** @param Closure(): SiteMap $store */
    #[DataProvider('stores')]
    public function testWhatIsMadeIsGiven(Closure $store): void
    {
        $site = $store();
        $site->show();
        self::assertEquals(new SiteState(), $site->oneAtATime($site->state(...)));
    }

    /** Another connection, as another request or the worker has, waits; also after one that failed it goes on. */
    public function testOnlyOneMakesThem(): void
    {
        self::$schema = PostgresSchema::create();
        $site = new PostgresSiteMap(new Database(self::$schema->pdo));
        $pdo = Connection::fromUrl((string) getenv('TEST_DATABASE_URL'));
        $pdo->exec("SET lock_timeout = '50ms'");
        $other = new PostgresSiteMap(new Database($pdo));
        $site->show();

        $hasToWait = $site->oneAtATime(static function () use ($site, $other): bool {
            try {
                $other->oneAtATime($site->state(...));
            } catch (RuntimeException $exception) {
                return str_contains($exception->getMessage(), 'lock timeout');
            }

            return false;
        });
        self::assertTrue($hasToWait);
        self::assertEquals(new SiteState(), $other->oneAtATime($site->state(...)));

        try {
            $site->oneAtATime(static fn (): never => throw new RuntimeException('Broken'));
        } catch (RuntimeException $exception) {
            self::assertSame('Broken', $exception->getMessage());
        }
        self::assertEquals(new SiteState(), $other->oneAtATime($site->state(...)));
    }

    /** Only when something is new, as it is large; when they were made is kept each time. */
    public function testWrittenOnlyWhenOthers(): void
    {
        self::$schema = PostgresSchema::create();
        $pdo = self::$schema->pdo;
        $pdo->exec('CREATE TABLE writes (id INTEGER);'
            . ' CREATE FUNCTION count_write() RETURNS trigger LANGUAGE plpgsql'
            . ' AS $$ BEGIN INSERT INTO writes VALUES (1); RETURN NEW; END $$;'
            . ' CREATE TRIGGER writes AFTER UPDATE OF places ON site_places'
            . ' FOR EACH ROW EXECUTE FUNCTION count_write()');
        $database = new Database($pdo);
        $writes = static fn (): int => $database->rows('SELECT COUNT(*) AS writes FROM writes')[0]->number('writes');
        $site = new PostgresSiteMap($database);
        $at = new DateTimeImmutable('2026-05-10T12:00:00Z');
        $site->show();

        $site->keep(self::places(), 'said', $at);
        $site->keep(self::places(), 'said', $at->modify('+1 day'));
        self::assertSame(1, $writes());
        self::assertEquals($at->modify('+1 day'), $site->state()?->madeAt);

        $site->keep(new SitePlaces([], [], [], []), 'said', $at);
        self::assertSame(2, $writes());
    }

    /** What is kept for everyone to read: each field here was named on purpose. */
    public function testNothingElseIsKept(): void
    {
        self::$schema = PostgresSchema::create();
        $database = new Database(self::$schema->pdo);
        $site = new PostgresSiteMap($database);
        $site->show();
        $site->keep(self::places(), 'said', new DateTimeImmutable('2026-05-10T12:00:00Z'));

        $kept = $database->rows('SELECT places FROM site_places')[0]->text('places');
        $area = static fn (string $name, int $strength): array => [
            'name' => $name,
            'strength' => $strength,
            'shape' => ['ring', 'islet'],
        ];
        self::assertSame([
            'countries' => [$area('Eastland', 1), $area('Westland', 5)],
            'regions' => [$area('Nørth', 3)],
            'towns' => [$area('Northtown', 2)],
            'summits' => [
                [
                    'name' => 'Kettle Hill',
                    'isPass' => false,
                    'elevation' => 437,
                    'latitude' => 11.5,
                    'longitude' => 21,
                ],
                [
                    'name' => 'Low Gap',
                    'isPass' => true,
                    'elevation' => null,
                    'latitude' => 10.5,
                    'longitude' => 21.0625,
                ],
            ],
        ], json_decode($kept, true));
    }

    private static function places(): SitePlaces
    {
        $area = static fn (string $name, int $strength): SiteArea => new SiteArea($name, $strength, ['ring', 'islet']);

        return new SitePlaces(
            [$area('Eastland', 1), $area('Westland', 5)],
            [$area('Nørth', 3)],
            [$area('Northtown', 2)],
            [
                new SiteSummit('Kettle Hill', false, 437, 11.5, 21.0),
                new SiteSummit('Low Gap', true, null, 10.5, 21.0625),
            ],
        );
    }
}
