<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The places the owner wants to visit, and those of them they were at. A spot is kept as a whole: whoever changes one
 * reads and keeps it within `oneAtATime()`.
 */
interface Spots
{
    /** One that was never used: for a new spot, or a new reference. */
    public function nextId(): Uuid;

    /** @return list<Spot> the one saved last first */
    public function all(): array;

    public function of(Uuid $id): ?Spot;

    /**
     * Changes spots while nobody else does: another change waits, and then reads what this one left.
     *
     * @template T
     * @param callable(): T $change
     * @return T
     */
    public function oneAtATime(callable $change): mixed;

    /** Keeps it with its references, in place of what was kept of it. */
    public function put(Spot $spot): void;

    /** Keeps the one and removes the other, both or none. */
    public function putInPlaceOf(Spot $spot, Uuid $gone): void;

    public function remove(Uuid $id): void;
}
