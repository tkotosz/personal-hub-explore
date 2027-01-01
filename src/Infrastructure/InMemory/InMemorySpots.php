<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Spot;
use App\Domain\Spots;
use App\Domain\Uuid;
use App\Infrastructure\RandomUuid;
use Closure;

/** The spots in memory: for the tests. */
final class InMemorySpots implements Spots
{
    /** @var ?Closure(Spots): mixed what another one changes while the next change waits for it */
    public ?Closure $meanwhile = null;
    /** @var array<string, Spot> by id */
    private array $spots = [];

    public function nextId(): Uuid
    {
        return RandomUuid::next();
    }

    public function all(): array
    {
        $spots = array_values($this->spots);
        usort($spots, static fn (Spot $a, Spot $b): int
            => [$b->savedAt, $b->id->asString()] <=> [$a->savedAt, $a->id->asString()]);

        return $spots;
    }

    public function of(Uuid $id): ?Spot
    {
        return $this->spots[$id->asString()] ?? null;
    }

    public function oneAtATime(callable $change): mixed
    {
        [$meanwhile, $this->meanwhile] = [$this->meanwhile, null];
        if ($meanwhile !== null) {
            $meanwhile($this);
        }

        return $change();
    }

    public function put(Spot $spot): void
    {
        $this->spots[$spot->id->asString()] = $spot;
    }

    public function putInPlaceOf(Spot $spot, Uuid $gone): void
    {
        $this->remove($gone);
        $this->put($spot);
    }

    public function remove(Uuid $id): void
    {
        unset($this->spots[$id->asString()]);
    }
}
