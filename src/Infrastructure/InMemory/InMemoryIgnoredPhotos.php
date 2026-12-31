<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\IgnoredPhotos;
use App\Domain\Peak;

/** The summits whose photos do not count, in memory: for the tests. */
final class InMemoryIgnoredPhotos implements IgnoredPhotos
{
    /** @var array<string, Peak> by id */
    private array $summits = [];

    public function summits(): array
    {
        return array_values($this->summits);
    }

    public function ignoreOn(Peak $summit): void
    {
        $this->summits[$summit->id->asString()] = $summit;
        ksort($this->summits);
    }

    public function countOn(Peak $summit): void
    {
        unset($this->summits[$summit->id->asString()]);
    }
}
