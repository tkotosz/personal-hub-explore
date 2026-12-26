<?php

declare(strict_types=1);

namespace App\Domain;

/** A country, a region of it, or a town: what the owner can say something about. */
final readonly class Place
{
    public function __construct(
        public CountryCode $country,
        /** Null: the whole country. */
        public ?PlaceId $region = null,
        /** Null: the whole region, or the whole country. */
        public ?PlaceId $town = null,
    ) {
    }

    /** Null for a whole country. A town keeps its id when the map moves it to another region. */
    public function id(): ?PlaceId
    {
        return $this->town ?? $this->region;
    }

    public function equals(self $other): bool
    {
        return $this->country->equals($other->country) && $this->id()?->asString() === $other->id()?->asString();
    }

    /** Whether the other one is a part of it. */
    public function holds(self $other): bool
    {
        if ($this->town !== null || !$this->country->equals($other->country) || $this->equals($other)) {
            return false;
        }

        return $this->region === null || $this->region->asString() === $other->region?->asString();
    }
}
