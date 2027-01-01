<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\SiteArea;
use App\Domain\SiteState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** How strong a place is on the owner's site, and when the places there are made anew. */
final class SiteTest extends TestCase
{
    public function testStrengths(): void
    {
        self::assertSame(
            [1, 1, 2, 2, 3, 3, 4, 4, 5, 5],
            array_map(SiteArea::strengthOf(...), [0, 1, 2, 4, 5, 14, 15, 49, 50, 4000]),
        );
    }

    /** @return iterable<string, array{?string, string, bool}> */
    public static function times(): iterable
    {
        yield 'never made' => [null, '2026-05-10T12:00:00Z', true];
        yield 'later on the day' => ['2026-05-10T02:00:00Z', '2026-05-10T23:59:00Z', false];
        yield 'before the night' => ['2026-05-10T12:00:00Z', '2026-05-11T01:59:59Z', false];
        yield 'at night' => ['2026-05-10T12:00:00Z', '2026-05-11T02:00:00Z', true];
        yield 'made in the evening, while the worker was down at night' => [
            '2026-05-08T20:00:00Z',
            '2026-05-10T01:00:00Z',
            true,
        ];
        yield 'at night, in another zone' => ['2026-05-10T12:00:00Z', '2026-05-10T21:00:00-05:00', true];
    }

    #[DataProvider('times')]
    public function testOnceANight(?string $madeAt, string $now, bool $isDue): void
    {
        $state = new SiteState($madeAt === null ? null : new DateTimeImmutable($madeAt), 'said');

        self::assertSame($isDue, $state->isDueAt(new DateTimeImmutable($now), 'said'));
        self::assertTrue($state->isDueAt(new DateTimeImmutable($now), 'said more'));
    }
}
