<?php

declare(strict_types=1);

namespace App\Domain;

/** The summits whose photos do not count: the owner said that they were not there, so the position is wrong. */
interface IgnoredPhotos
{
    /** @return list<Peak> in no particular order */
    public function summits(): array;

    /** Said twice, it is kept once. */
    public function ignoreOn(Peak $summit): void;

    /** They count again; nothing happens when they did. */
    public function countOn(Peak $summit): void;
}
