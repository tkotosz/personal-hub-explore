<?php

declare(strict_types=1);

namespace App\Domain;

/** What the owner said about a place by hand: they were there, or they were not. It always wins. */
final readonly class Mark
{
    private function __construct(
        public CountryCode $country,
        /** Null: it is about the whole country. */
        public ?RegionId $region,
        public bool $been,
        /** When they were there, if they said it. */
        public ?Year $year,
    ) {
    }

    public static function been(CountryCode $country, ?RegionId $region, ?Year $year): self
    {
        return new self($country, $region, true, $year);
    }

    public static function notBeen(CountryCode $country, ?RegionId $region): self
    {
        return new self($country, $region, false, null);
    }

    public function isAbout(CountryCode $country, ?RegionId $region): bool
    {
        return $this->country->equals($country) && $this->region?->asString() === $region?->asString();
    }

    /** They cannot both be true: someone who was in a region was in its country. */
    public function contradicts(self $other): bool
    {
        return $this->country->equals($other->country)
            && ($this->region === null) !== ($other->region === null)
            && $this->been !== $other->been
            && ($this->region === null ? $other : $this)->been;
    }
}
