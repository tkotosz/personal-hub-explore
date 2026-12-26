<?php

declare(strict_types=1);

namespace App\Infrastructure\OpenStreetMap;

/** A settlement on the map, as one point. */
final readonly class MapPlace
{
    /** The kinds that are read, the largest first. */
    public const array KINDS = ['city', 'town', 'village', 'suburb', 'hamlet'];

    /** @param array{float, float} $position latitude and longitude, in degrees */
    public function __construct(public string $name, public string $kind, public array $position)
    {
    }

    /** Whether it makes a better center for a town of this name: its own name comes first, then the larger kind. */
    public function isBetterThan(?self $other, string $town): bool
    {
        return $other === null || [!$this->isNamed($town), $this->rank()] < [!$other->isNamed($town), $other->rank()];
    }

    /** A place with names in two languages has both, as `One/Two`. */
    private function isNamed(string $name): bool
    {
        $names = static fn (string $all): array => array_map(trim(...), [$all, ...explode('/', $all)]);

        return array_intersect($names($this->name), $names($name)) !== [];
    }

    /** 0 for the largest kind. */
    private function rank(): int
    {
        $rank = array_search($this->kind, self::KINDS, true);

        return $rank === false ? count(self::KINDS) : $rank;
    }
}
