<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The places on the map of the owner's site: a copy made for it, and all that the public API reads. */
interface SiteMap
{
    /** Null while the owner does not show them, as at first. */
    public function state(): ?SiteState;

    /** Null while the owner does not show them, and until they were made once. */
    public function places(): ?SitePlaces;

    /** They are there once they were made (`keep()`). Shown already, they stay as they are. */
    public function show(): void;

    /** The places are deleted with it. */
    public function hide(): void;

    /**
     * Makes the places while nobody else does, in this process or another: waits until they are done. Who made them
     * from what the owner had said earlier can't put them in place of newer ones then.
     *
     * @template T
     * @param callable(): T $make reads what the owner said, and keeps the places
     * @return T
     */
    public function oneAtATime(callable $make): mixed;

    /**
     * In place of those before; written only when they are others. When the owner took them off meanwhile nothing
     * happens.
     *
     * @param string $basis what the owner had said before they were made
     */
    public function keep(SitePlaces $places, string $basis, DateTimeImmutable $madeAt): void;
}
