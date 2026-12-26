<?php

declare(strict_types=1);

namespace App\Application\DrawBorders\Data;

/** The border of a country, those of its regions, or those of some regions or towns. */
final readonly class BordersToDraw
{
    /**
     * @param list<string> $regions ids
     * @param list<string> $towns ids
     */
    private function __construct(
        public ?string $country,
        public ?string $regionsOf,
        public array $regions,
        public array $towns,
    ) {
    }

    public static function ofCountry(string $code): self
    {
        return new self($code, null, [], []);
    }

    public static function ofRegionsIn(string $country): self
    {
        return new self(null, $country, [], []);
    }

    /** @param list<string> $ids */
    public static function ofRegions(array $ids): self
    {
        return new self(null, null, $ids, []);
    }

    /** @param list<string> $ids */
    public static function ofTowns(array $ids): self
    {
        return new self(null, null, [], $ids);
    }
}
