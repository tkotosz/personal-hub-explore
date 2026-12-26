<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\CountryCode;
use App\Domain\Mark;
use App\Domain\Marks;
use App\Domain\RegionId;

/** The marks in memory: for the tests. */
final class InMemoryMarks implements Marks
{
    /** @var list<Mark> */
    private array $marks = [];

    public function all(): array
    {
        return $this->marks;
    }

    public function put(Mark $mark): void
    {
        $this->marks = array_values(array_filter(
            $this->marks,
            static fn (Mark $kept): bool => !$mark->contradicts($kept)
                && !$mark->isAbout($kept->country, $kept->region),
        ));
        $this->marks[] = $mark;
    }

    public function remove(CountryCode $country, ?RegionId $region): void
    {
        $this->marks = array_values(array_filter(
            $this->marks,
            static fn (Mark $kept): bool => !$kept->isAbout($country, $region),
        ));
    }
}
