<?php

declare(strict_types=1);

namespace App\Domain;

/** Where two spots are nearest to each other. */
final readonly class Near
{
    public function __construct(
        /** From the one to the other; 0 where they meet. */
        public float $meters,
        /** How far along the route of the first that is; null when it has none. */
        public ?float $along,
        /** How far along the route of the other. */
        public ?float $alongOther,
    ) {
    }
}
