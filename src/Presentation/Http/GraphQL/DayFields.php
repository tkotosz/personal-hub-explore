<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Domain\DayThere;

/** A day somewhere, as the type `ExploreDay`. */
final readonly class DayFields
{
    /** @return array<string, mixed> */
    public static function of(DayThere $day): array
    {
        return [
            'day' => $day->day->asString(),
            'activities' => array_map(static fn (string $id): array => ['id' => $id], $day->activities),
            'photoCount' => count($day->photos),
            'photoIds' => static fn (mixed $root, array $args): array => array_slice(
                $day->photos,
                0,
                is_int($args['first'] ?? null) ? max(0, $args['first']) : 0,
            ),
        ];
    }
}
