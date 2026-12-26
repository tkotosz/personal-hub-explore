<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\CountryCode;
use App\Domain\Mark;
use App\Domain\Marks;
use App\Domain\Place;
use App\Domain\Year;

/** The marks in the table `marks`. */
final readonly class PostgresMarks implements Marks
{
    public function __construct(private Database $database)
    {
    }

    public function all(): array
    {
        return array_map(static function (Row $row): Mark {
            $place = new Place(
                CountryCode::fromTrusted($row->text('country')),
                $row->placeOrNull('region'),
                $row->placeOrNull('town'),
            );
            $year = $row->numberOrNull('year');

            return $row->isTrue('been')
                ? Mark::been($place, $year === null ? null : Year::fromTrusted($year))
                : Mark::notBeen($place);
        }, $this->database->rows('SELECT country, region, town, been, year FROM marks'
            . ' ORDER BY country, region NULLS FIRST, town NULLS FIRST'));
    }

    public function put(Mark $mark): void
    {
        $statements = [];
        foreach ($this->all() as $kept) {
            if ($mark->contradicts($kept) || $mark->place->equals($kept->place)) {
                $statements[] = self::removal($kept->place);
            }
        }
        $statements[] = [
            'INSERT INTO marks (country, region, town, been, year)'
            . ' VALUES (:country, :region, :town, CAST(:been AS boolean), :year)',
            [
                'country' => $mark->place->country->asString(),
                'region' => $mark->place->region?->asString(),
                'town' => $mark->place->town?->asString(),
                'been' => $mark->been ? 'true' : 'false',
                'year' => $mark->year?->year,
            ],
        ];
        $this->database->change($statements);
    }

    public function remove(Place $place): void
    {
        $this->database->change([self::removal($place)]);
    }

    /** @return array{string, array<string, string|int|null>} */
    private static function removal(Place $place): array
    {
        return [
            'DELETE FROM marks WHERE country = :country'
            . ' AND COALESCE(town, region) IS NOT DISTINCT FROM CAST(:id AS text)',
            ['country' => $place->country->asString(), 'id' => $place->id()?->asString()],
        ];
    }
}
