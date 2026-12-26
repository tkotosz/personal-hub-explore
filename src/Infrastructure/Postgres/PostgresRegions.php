<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\CountryCode;
use App\Domain\Outline;
use App\Domain\PlaceId;
use App\Domain\Region;
use App\Domain\RegionBorder;
use App\Domain\RegionReading;
use App\Domain\Regions;
use App\Infrastructure\DrawnShape;
use DateTimeImmutable;

use function Safe\json_encode;

/** The regions in the table `regions`, what was asked for in `region_readings`. */
final readonly class PostgresRegions implements Regions
{
    private const string BY_NAME = ' ORDER BY name COLLATE "und-x-icu", id';

    public function __construct(private Database $database)
    {
    }

    public function want(array $countries): void
    {
        $this->database->change(array_map(static fn (CountryCode $country): array => [
            'INSERT INTO region_readings (country) VALUES (:country) ON CONFLICT DO NOTHING',
            ['country' => $country->asString()],
        ], $countries));
    }

    public function readings(): array
    {
        return array_map(
            static fn (Row $row): RegionReading => new RegionReading(
                CountryCode::fromTrusted($row->text('country')),
                Times::read($row->textOrNull('read_at')),
                Times::read($row->textOrNull('failed_at')),
            ),
            $this->database->rows('SELECT country, ' . Times::column('read_at') . ', ' . Times::column('failed_at')
                . ' FROM region_readings ORDER BY position'),
        );
    }

    public function keep(CountryCode $country, array $regions, DateTimeImmutable $readAt): void
    {
        $code = $country->asString();
        $statements = [
            [
                'INSERT INTO region_readings (country, read_at) VALUES (:country, CAST(:read AS timestamptz))'
                . ' ON CONFLICT (country) DO UPDATE SET read_at = EXCLUDED.read_at, failed_at = NULL',
                ['country' => $code, 'read' => Times::write($readAt)],
            ],
            ['DELETE FROM regions WHERE country = :country', ['country' => $code]],
        ];
        foreach ($regions as $border) {
            $statements[] = [
                'INSERT INTO regions (id, country, name, outline, shape)'
                . ' VALUES (:id, :country, :name, CAST(:outline AS jsonb), CAST(:shape AS jsonb))',
                [
                    'id' => $border->region->id->asString(),
                    'country' => $code,
                    'name' => $border->region->name,
                    'outline' => json_encode($border->outline->encoded()),
                    'shape' => json_encode(DrawnShape::of($border->outline)),
                ],
            ];
        }
        $this->database->change($statements);
    }

    public function failed(CountryCode $country, DateTimeImmutable $at): void
    {
        $this->database->change([[
            'UPDATE region_readings SET failed_at = CAST(:at AS timestamptz) WHERE country = :country',
            ['at' => Times::write($at), 'country' => $country->asString()],
        ]]);
    }

    public function version(): string
    {
        return $this->database->rows(
            "SELECT COALESCE(md5(string_agg(id || outline_version, ',' ORDER BY id)), '') AS version FROM regions",
        )[0]->text('version');
    }

    public function in(CountryCode $country): array
    {
        return array_map(self::region(...), $this->database->rows(
            'SELECT id, country, name FROM regions WHERE country = :country' . self::BY_NAME,
            ['country' => $country->asString()],
        ));
    }

    public function of(PlaceId $id): ?Region
    {
        $rows = $this->database->rows(
            'SELECT id, country, name FROM regions WHERE id = :id',
            ['id' => $id->asString()],
        );

        return $rows === [] ? null : self::region($rows[0]);
    }

    public function counts(): array
    {
        $counts = [];
        foreach ($this->database->rows('SELECT country, COUNT(*) AS regions FROM regions GROUP BY country') as $row) {
            $counts[$row->text('country')] = $row->number('regions');
        }

        return $counts;
    }

    public function borders(CountryCode $country): array
    {
        return array_map(
            static fn (Row $row): RegionBorder => new RegionBorder(
                self::region($row),
                Outline::fromTrusted($row->texts('outline')),
            ),
            $this->database->rows(
                'SELECT id, country, name, outline::text AS outline FROM regions WHERE country = :country'
                . self::BY_NAME,
                ['country' => $country->asString()],
            ),
        );
    }

    public function shapesIn(CountryCode $country): array
    {
        return $this->shapesWhere('country = :country', ['country' => $country->asString()]);
    }

    public function shapes(array $ids): array
    {
        return $this->shapesWhere(
            'id IN (SELECT jsonb_array_elements_text(CAST(:ids AS jsonb)))',
            ['ids' => json_encode(array_map(static fn (PlaceId $id): string => $id->asString(), $ids))],
        );
    }

    /**
     * @param array<string, string> $values
     * @return array<string, list<string>>
     */
    private function shapesWhere(string $where, array $values): array
    {
        $shapes = [];
        $rows = $this->database->rows(
            'SELECT id, shape::text AS shape FROM regions WHERE ' . $where . self::BY_NAME,
            $values,
        );
        foreach ($rows as $row) {
            $shapes[$row->text('id')] = $row->texts('shape');
        }

        return $shapes;
    }

    private static function region(Row $row): Region
    {
        return new Region(
            PlaceId::fromTrusted($row->text('id')),
            CountryCode::fromTrusted($row->text('country')),
            $row->text('name'),
        );
    }
}
