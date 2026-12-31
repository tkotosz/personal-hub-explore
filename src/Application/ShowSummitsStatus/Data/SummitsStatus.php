<?php

declare(strict_types=1);

namespace App\Application\ShowSummitsStatus\Data;

use App\Domain\CountryCode;
use DateTimeImmutable;

final readonly class SummitsStatus
{
    /**
     * @param list<array{CountryCode, int, DateTimeImmutable}> $countries those whose peaks were read: how many peaks
     *     and passes it has, and when they were read
     * @param list<string> $elsewhere the ids of the activities that were only in other countries, the latest first
     */
    public function __construct(public array $countries, public array $elsewhere)
    {
    }
}
