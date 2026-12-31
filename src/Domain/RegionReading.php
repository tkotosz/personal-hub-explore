<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** How far a country's regions are read: borders change seldom, so they are read again only now and then. */
final readonly class RegionReading
{
    private const int DAYS = 30;
    private const int MINUTES_AFTER_FAILURE = 30;
    private const int MINUTES_WORTH_WAITING = 10;

    public function __construct(
        public CountryCode $country,
        /** When they were last read; null before the first time. */
        public ?DateTimeImmutable $readAt = null,
        /** When reading them last failed; null once it worked. */
        public ?DateTimeImmutable $failedAt = null,
    ) {
    }

    public function isDueAt(DateTimeImmutable $now): bool
    {
        if ($this->failedAt !== null) {
            return $now >= $this->failedAt->modify('+' . self::MINUTES_AFTER_FAILURE . ' minutes');
        }

        return $this->readAt === null || $now >= $this->readAt->modify('+' . self::DAYS . ' days');
    }

    /** Never read, but now or soon after a failure: worth waiting for, as it is read in the next minutes. */
    public function isComingAt(DateTimeImmutable $now): bool
    {
        return $this->readAt === null
            && $this->isDueAt($now->modify('+' . self::MINUTES_WORTH_WAITING . ' minutes'));
    }
}
