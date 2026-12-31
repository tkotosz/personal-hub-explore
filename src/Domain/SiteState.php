<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

/** How the places on the owner's site are, while they are shown. */
final readonly class SiteState
{
    /** The hour in UTC they are made anew at each night. */
    private const int HOUR = 2;

    public function __construct(
        /** When they were last made, also when nothing was new; null before the first time. */
        public ?DateTimeImmutable $madeAt = null,
        /** What the owner had said when they were made (`SiteLayer`). */
        public string $basis = '',
        public int $countries = 0,
        public int $towns = 0,
        public int $summits = 0,
    ) {
    }

    /** Once a night, and whenever what the owner said is something else now. */
    public function isDueAt(DateTimeImmutable $now, string $basis): bool
    {
        $night = $now->setTimezone(new DateTimeZone('UTC'))->setTime(self::HOUR, 0);
        if ($night > $now) {
            $night = $night->modify('-1 day');
        }

        return $this->madeAt === null || $this->madeAt < $night || $this->basis !== $basis;
    }
}
