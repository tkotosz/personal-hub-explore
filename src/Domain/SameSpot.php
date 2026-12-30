<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Says which spot a place is already. The map often has one sight twice, each with an id of its own, so the name and
 * the distance count too. What is not certain is only similar: then somebody has to say it.
 */
final readonly class SameSpot
{
    /** A spot of the same name this near is the same one. */
    public const float SAME_METERS = 2_000.0;
    /** Of the same name but farther away: perhaps a large lake, perhaps another village of that name. */
    private const float SIMILAR_METERS = 25_000.0;
    /** So near, two names can be of one place, unless the map knows both. */
    private const float BESIDE_METERS = 200.0;

    /** @param list<Spot> $spots */
    public static function byMapId(array $spots, ?MapId $mapId): ?Spot
    {
        return $mapId === null ? null : array_find(
            $spots,
            static fn (Spot $spot): bool => $spot->mapId?->equals($mapId) ?? false,
        );
    }

    /** @param list<Spot> $spots */
    public static function byName(array $spots, SpotName $name, Position $position): ?Spot
    {
        $folded = $name->folded();

        return array_find(
            self::nearestFirst($spots, $position),
            static fn (Spot $spot): bool => $spot->position->metersTo($position) <= self::SAME_METERS
                && $spot->name->folded()->equals($folded),
        );
    }

    /**
     * @param list<Spot> $spots
     * @return list<Spot> the nearest first
     */
    public static function similar(array $spots, SpotName $name, Position $position, ?MapId $mapId): array
    {
        $folded = $name->folded();

        return array_values(array_filter(
            self::nearestFirst($spots, $position),
            static function (Spot $spot) use ($folded, $position, $mapId): bool {
                $meters = $spot->position->metersTo($position);
                $other = $spot->name->folded();

                return ($meters <= self::SIMILAR_METERS && $other->equals($folded))
                    || ($meters <= self::SAME_METERS && $other->resembles($folded))
                    || ($meters <= self::BESIDE_METERS && ($mapId === null || $spot->mapId === null));
            },
        ));
    }

    /**
     * @param list<Spot> $spots
     * @return list<Spot>
     */
    private static function nearestFirst(array $spots, Position $position): array
    {
        usort($spots, static fn (Spot $a, Spot $b): int
            => $a->position->metersTo($position) <=> $b->position->metersTo($position));

        return $spots;
    }
}
