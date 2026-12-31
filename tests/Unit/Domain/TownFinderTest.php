<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\CountryCode;
use App\Domain\TownFinder;
use App\Domain\TownVisit;
use App\Infrastructure\InMemory\InMemoryTowns;
use App\Tests\Support\InventedWorld;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** How close is close enough, and towns over many squares of the map. */
final class TownFinderTest extends TestCase
{
    /** @return iterable<string, array{float, ?bool}> */
    public static function places(): iterable
    {
        yield 'just within a kilometer of the center' => [10.5089, true];
        yield 'just farther' => [10.5091, false];
        yield 'outside the border' => [10.61, null];
    }

    #[DataProvider('places')]
    public function testHowCloseIsClose(float $latitude, ?bool $reached): void
    {
        $found = $this->finder()->find([[[$latitude, 21.0, 0]]]);

        self::assertSame(
            $reached === null ? [] : [$reached],
            array_map(static fn (TownVisit $visit): bool => $visit->isReached(), $found),
        );
    }

    public function testALongWayOverManySquares(): void
    {
        $finder = $this->finder();
        $way = [[[10.5, 20.0, 0], [10.5, 21.95, 9000]]];

        self::assertSame(['relation/12'], $this->idsOf($finder->find($way)));
        // farther than the squares it holds, and back
        $finder->find([[[10.0, 30.0, 0], [10.0, 75.0, 9000]]]);
        self::assertSame(['relation/12'], $this->idsOf($finder->find($way)));
    }

    public function testWhenItWasEnteredAndReachedFirst(): void
    {
        // 1.2 degrees north in 1200 seconds, a second for each thousandth, and back
        $found = $this->finder()->find([[[10.0, 21.0, 1000], [11.2, 21.0, 2200], [10.0, 21.0, 3400]]]);

        self::assertCount(1, $found);
        self::assertEqualsWithDelta(1400, $found[0]->enteredAt->getTimestamp(), 1);
        self::assertEqualsWithDelta(1491, $found[0]->reachedAt?->getTimestamp(), 1);
    }

    public function testTheTownsAsTheyAreNow(): void
    {
        $towns = new InMemoryTowns();
        $finder = new TownFinder($towns);
        self::assertSame([], $this->idsOf($finder->find([[[10.5, 21.0, 0]]])));

        $this->fill($towns);
        self::assertSame(['relation/12'], $this->idsOf($finder->find([[[10.5, 21.0, 0]]])));

        $towns->keep(CountryCode::fromTrusted('XW'), [], new DateTimeImmutable());
        self::assertSame([], $this->idsOf($finder->find([[[10.5, 21.0, 0]]])));
    }

    private function finder(): TownFinder
    {
        $towns = new InMemoryTowns();
        $this->fill($towns);

        return new TownFinder($towns);
    }

    private function fill(InMemoryTowns $towns): void
    {
        $south = InventedWorld::map()->regions['XW'][1]->region;
        $towns->keep(CountryCode::fromTrusted('XW'), [
            InventedWorld::town(12, $south, 'Southtown', [10.5, 21.0], InventedWorld::box(10.4, 10.6, 20.9, 21.1)),
        ], new DateTimeImmutable());
    }

    /**
     * @param list<TownVisit> $visits
     * @return list<?string>
     */
    private function idsOf(array $visits): array
    {
        return array_map(static fn (TownVisit $visit): ?string => $visit->place->id()?->asString(), $visits);
    }
}
