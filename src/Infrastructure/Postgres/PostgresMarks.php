<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\CountryCode;
use App\Domain\Mark;
use App\Domain\Marks;
use App\Domain\RegionId;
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
            $country = CountryCode::fromTrusted($row->text('country'));
            $region = $row->textOrNull('region') === null ? null : RegionId::fromTrusted($row->text('region'));
            $year = $row->numberOrNull('year');

            return $row->isTrue('been')
                ? Mark::been($country, $region, $year === null ? null : Year::fromTrusted($year))
                : Mark::notBeen($country, $region);
        }, $this->database->rows('SELECT country, region, been, year FROM marks ORDER BY country, region NULLS FIRST'));
    }

    public function put(Mark $mark): void
    {
        $statements = [];
        foreach ($this->all() as $kept) {
            if ($mark->contradicts($kept) || $mark->isAbout($kept->country, $kept->region)) {
                $statements[] = self::removal($kept->country, $kept->region);
            }
        }
        $statements[] = [
            'INSERT INTO marks (country, region, been, year) VALUES (:country, :region, CAST(:been AS boolean), :year)',
            [
                'country' => $mark->country->asString(),
                'region' => $mark->region?->asString(),
                'been' => $mark->been ? 'true' : 'false',
                'year' => $mark->year?->year,
            ],
        ];
        $this->database->change($statements);
    }

    public function remove(CountryCode $country, ?RegionId $region): void
    {
        $this->database->change([self::removal($country, $region)]);
    }

    /** @return array{string, array<string, string|int|null>} */
    private static function removal(CountryCode $country, ?RegionId $region): array
    {
        return [
            'DELETE FROM marks WHERE country = :country AND region IS NOT DISTINCT FROM CAST(:region AS text)',
            ['country' => $country->asString(), 'region' => $region?->asString()],
        ];
    }
}
