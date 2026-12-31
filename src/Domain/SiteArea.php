<?php

declare(strict_types=1);

namespace App\Domain;

/** A country, a region or a town the owner was in, as their site shows it: without its id and its days. */
final readonly class SiteArea
{
    /**
     * From how many days on it is 2, 3, 4 and 5: each about three times the one before, as most places have a few days
     * and those near home have hundreds. The same for countries, regions and towns, whatever the others have.
     */
    private const array DAYS = [2, 5, 15, 50];

    /** @param list<string> $shape its outlines, as `SimplerShape` writes them */
    public function __construct(
        public string $name,
        /** How much the owner was there, 1 to 5. */
        public int $strength,
        public array $shape,
    ) {
    }

    /** @param int $days none: the owner only said that they were there */
    public static function strengthOf(int $days): int
    {
        return 1 + count(array_filter(self::DAYS, static fn (int $from): bool => $days >= $from));
    }
}
