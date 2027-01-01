<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\CountryCode;
use App\Domain\MapId;
use App\Domain\Position;
use App\Domain\Route;
use App\Domain\Spot;
use App\Domain\SpotKind;
use App\Domain\SpotName;
use App\Domain\SpotNote;
use App\Domain\SpotReference;
use App\Domain\Spots;
use App\Domain\WebAddress;
use App\Infrastructure\InMemory\InMemorySpots;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresSpots;
use App\Tests\Support\PostgresSchema;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/** The same cases for the spots, in memory and in PostgreSQL. */
final class SpotsTest extends TestCase
{
    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): Spots}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): Spots => new InMemorySpots()];
        yield 'PostgreSQL' => [static function (): Spots {
            self::$schema = PostgresSchema::create();

            return new PostgresSpots(new Database(self::$schema->pdo));
        }];
    }

    /** @param Closure(): Spots $store */
    #[DataProvider('stores')]
    public function testSpotsAreKeptAsTheyWerePut(Closure $store): void
    {
        $spots = $store();
        $full = self::full($spots);
        $bare = self::bare($spots, '2026-05-11T12:00:00Z');
        self::assertSame([], $spots->all());
        self::assertNull($spots->of($full->id));

        $spots->put($full);
        $spots->put($bare);

        self::assertEquals([$bare, $full], $spots->all(), 'the one saved last first');
        self::assertEquals($full, $spots->of($full->id));
        self::assertEquals($bare, $spots->of($bare->id));
    }

    /** @param Closure(): Spots $store */
    #[DataProvider('stores')]
    public function testASpotIsPutInPlaceOfWhatItWas(Closure $store): void
    {
        $spots = $store();
        $full = self::full($spots);
        $spots->put($full);
        $changed = new Spot(
            $full->id,
            SpotName::fromTrusted('Golden Falls'),
            SpotKind::Water,
            Position::fromTrusted(-1.25, -2.5),
            null,
            null,
            null,
            false,
            false,
            [$full->references[1]],
            $full->savedAt,
        );

        $spots->put($changed);

        self::assertEquals([$changed], $spots->all());
    }

    /** @param Closure(): Spots $store */
    #[DataProvider('stores')]
    public function testARouteIsKeptAndTakenAway(Closure $store): void
    {
        $spots = $store();
        // a backslash and a quote are in the format's alphabet
        $lines = ['_p~iF~ps|U_ulLnnqC', 'a\\"b?'];
        $exact = self::full($spots)->withRoute(Route::fromTrusted(true, 1234.5678, $lines), null);
        $straight = self::bare($spots, '2026-05-11T12:00:00Z')
            ->withRoute(Route::fromTrusted(false, 111_195.0, ['_p~iF~ps|U_ulLnnqC']), CountryCode::fromTrusted('XW'));

        $spots->put($exact);
        $spots->put($straight);

        self::assertEquals([$straight, $exact], $spots->all());
        self::assertEquals($exact, $spots->of($exact->id));

        $spots->put($exact->withoutRoute());

        self::assertEquals($exact->withoutRoute(), $spots->of($exact->id));
    }

    /** @param Closure(): Spots $store */
    #[DataProvider('stores')]
    public function testOneInPlaceOfTwo(Closure $store): void
    {
        $spots = $store();
        $full = self::full($spots);
        $bare = self::bare($spots, '2026-05-11T12:00:00Z');
        $spots->put($full);
        $spots->put($bare);
        // it takes the references and the id in the map of the one that goes
        $merged = $bare->mergedWith($full);

        $spots->putInPlaceOf($merged, $full->id);

        self::assertEquals([$merged], $spots->all());
        self::assertEquals($full->references, $spots->all()[0]->references);
    }

    /** @param Closure(): Spots $store */
    #[DataProvider('stores')]
    public function testRemoved(Closure $store): void
    {
        $spots = $store();
        $full = self::full($spots);
        $spots->put($full);
        // the same video on another spot stays there
        $other = self::bare($spots, '2026-05-11T12:00:00Z')->filledWith(null, null, null, false, [
            self::reference($spots, 'https://example.com/2', null, $full->savedAt),
        ]);
        $spots->put($other);

        $spots->remove($full->id);
        $spots->remove($full->id);

        self::assertEquals([$other], $spots->all());
    }

    /** @param Closure(): Spots $store */
    #[DataProvider('stores')]
    public function testEveryIdIsNew(Closure $store): void
    {
        $spots = $store();

        self::assertFalse($spots->nextId()->equals($spots->nextId()));
    }

    /** Another connection, as another request has, waits; also after one that failed it goes on. */
    public function testOneChangeWaitsForTheOther(): void
    {
        self::$schema = PostgresSchema::create();
        $spots = new PostgresSpots(new Database(self::$schema->pdo));
        $pdo = Connection::fromUrl((string) getenv('TEST_DATABASE_URL'));
        $pdo->exec("SET lock_timeout = '50ms'");
        $other = new PostgresSpots(new Database($pdo));

        $hasToWait = $spots->oneAtATime(static function () use ($other): bool {
            try {
                return $other->oneAtATime(static fn (): bool => false);
            } catch (RuntimeException $exception) {
                return str_contains($exception->getMessage(), 'lock timeout');
            }
        });
        self::assertTrue($hasToWait);

        try {
            $spots->oneAtATime(static fn (): never => throw new RuntimeException('Broken'));
        } catch (RuntimeException $exception) {
            self::assertSame('Broken', $exception->getMessage());
        }
        self::assertSame([], $other->oneAtATime($spots->all(...)));
    }

    private static function full(Spots $spots): Spot
    {
        $at = new SafeDateTimeImmutable('2026-05-10T12:00:00.123456Z');

        return new Spot(
            $spots->nextId(),
            SpotName::fromTrusted('Ezüst-vízesés'),
            SpotKind::Waterfall,
            Position::fromTrusted(46.3986176, 14.0927488),
            MapId::fromTrusted('way/1'),
            CountryCode::fromTrusted('XW'),
            SpotNote::fromTrusted("Go in spring\nBring a towel"),
            true,
            true,
            [
                self::reference($spots, 'https://example.com/2', null, $at),
                self::reference($spots, 'https://example.com/1', 'Ten places', $at),
            ],
            $at,
        );
    }

    private static function bare(Spots $spots, string $at): Spot
    {
        return new Spot(
            $spots->nextId(),
            SpotName::fromTrusted('Blue Lake'),
            SpotKind::Other,
            Position::fromTrusted(0.0, -21.0),
            null,
            null,
            null,
            false,
            false,
            [],
            new SafeDateTimeImmutable($at),
        );
    }

    private static function reference(
        Spots $spots,
        string $url,
        ?string $title,
        DateTimeImmutable $at,
    ): SpotReference {
        return new SpotReference($spots->nextId(), WebAddress::fromTrusted($url), $title, $at);
    }
}
