<?php

declare(strict_types=1);

namespace App\Domain;

/** A town or a village with a local government of its own. */
final readonly class Town
{
    public function __construct(
        public PlaceId $id,
        public Region $region,
        public string $name,
    ) {
    }

    public function place(): Place
    {
        return new Place($this->region->country, $this->region->id, $this->id);
    }
}
