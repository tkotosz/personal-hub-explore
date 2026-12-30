<?php

declare(strict_types=1);

namespace App\Application\SearchMap\Data;

final readonly class MapQuery
{
    public function __construct(
        /** The name of the place, best with the town or the country beside it. */
        public string $words,
        public ?string $country = null,
    ) {
    }
}
