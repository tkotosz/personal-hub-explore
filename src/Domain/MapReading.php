<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * How far a country's towns are read, or its peaks: once after each time its regions were. So everything the map has of
 * a country is read in the same minutes, and what was found with it is looked up again only once.
 */
final readonly class MapReading
{
    private const int MINUTES_AFTER_FAILURE = 30;
    private const int MINUTES_WORTH_WAITING = 10;

    public function __construct(
        public CountryCode $country,
        /** When they were last read; null before the first time. */
        public ?DateTimeImmutable $readAt = null,
        /** When reading them last failed; null once it worked. */
        public ?DateTimeImmutable $failedAt = null,
        /** When the country's regions were last read. */
        public ?DateTimeImmutable $regionsReadAt = null,
    ) {
    }

    public function afterRegionsOf(?DateTimeImmutable $readAt): self
    {
        return new self($this->country, $this->readAt, $this->failedAt, $readAt);
    }

    public function isDueAt(DateTimeImmutable $now): bool
    {
        return $this->isBehind() && ($this->failedAt === null
            || $now >= $this->failedAt->modify('+' . self::MINUTES_AFTER_FAILURE . ' minutes'));
    }

    /** To be read, now or soon after a failure: worth waiting for, as it is read in the next minutes. */
    public function isComingAt(DateTimeImmutable $now): bool
    {
        return $this->isDueAt($now->modify('+' . self::MINUTES_WORTH_WAITING . ' minutes'));
    }

    private function isBehind(): bool
    {
        return $this->regionsReadAt !== null && ($this->readAt === null || $this->readAt < $this->regionsReadAt);
    }
}
