<?php

declare(strict_types=1);

namespace App\Domain;

/** The places the owner wants to visit, and those of them they were at. */
interface Spots
{
    /** One that was never used: for a new spot, or a new reference. */
    public function nextId(): Uuid;

    /** @return list<Spot> the one saved last first */
    public function all(): array;

    public function of(Uuid $id): ?Spot;

    /** Keeps it with its references, in place of what was kept of it. */
    public function put(Spot $spot): void;

    /** Keeps the one and removes the other, both or none. */
    public function putInPlaceOf(Spot $spot, Uuid $gone): void;

    public function remove(Uuid $id): void;
}
