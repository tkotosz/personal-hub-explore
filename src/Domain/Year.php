<?php

declare(strict_types=1);

namespace App\Domain;

/** A year someone was somewhere. */
final readonly class Year
{
    private const int FIRST = 1900;

    private function __construct(public int $year)
    {
    }

    public static function from(int $year, int $thisYear): self|InvalidValue
    {
        return $year >= self::FIRST && $year <= $thisYear
            ? new self($year)
            : new InvalidValue('year', 'INVALID', sprintf('The year is %d to %d.', self::FIRST, $thisYear));
    }

    public static function fromTrusted(int $year): self
    {
        return new self($year);
    }

    public function firstDay(): Day
    {
        return Day::fromTrusted("$this->year-01-01");
    }

    public function lastDay(): Day
    {
        return Day::fromTrusted("$this->year-12-31");
    }
}
