<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/** A day at the place where something happened. */
final readonly class Day
{
    private const int DEGREES_PER_HOUR = 15;

    private function __construct(private string $day)
    {
    }

    public static function from(string $day): self|InvalidValue
    {
        $time = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone('UTC'));

        return $time !== false && $time->format('Y-m-d') === $day
            ? new self($day)
            : new InvalidValue('day', 'INVALID', 'A day is written as 2026-05-01.');
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $day): self
    {
        $valid = self::from($day);

        return $valid instanceof self ? $valid : throw new RuntimeException("Stored day \"$day\" is not one");
    }

    /** The day it was there by the sun: within an hour or two of the clocks, without a map of the time zones. */
    public static function at(DateTimeImmutable $time, float $longitude): self
    {
        $hours = (int) round($longitude / self::DEGREES_PER_HOUR);

        return new self($time->setTimezone(new DateTimeZone('UTC'))->modify("$hours hours")->format('Y-m-d'));
    }

    public function asString(): string
    {
        return $this->day;
    }

    public function isBefore(self $other): bool
    {
        return $this->day < $other->day;
    }
}
