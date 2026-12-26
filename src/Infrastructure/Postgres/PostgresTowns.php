<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Area;
use App\Domain\CountryCode;
use App\Domain\Outline;
use App\Domain\PlaceId;
use App\Domain\Region;
use App\Domain\Town;
use App\Domain\TownBorder;
use App\Domain\TownReading;
use App\Domain\Towns;
use DateTimeImmutable;

use function Safe\json_encode;

/** The towns in the table `towns`, when they were read in `town_readings`. */
final readonly class PostgresTowns implements Towns
{
    private const string TOWN = 'SELECT t.id, t.country, t.region, r.name AS region_name, t.name';
    private const string FROM = ' FROM towns t JOIN regions r ON r.id = t.region';
    private const string BY_NAME = ' ORDER BY t.name COLLATE "und-x-icu", t.id';
    /** Rows written at once. */
    private const int AT_ONCE = 500;

    public function __construct(private Database $database)
    {
    }

    public function readings(): array
    {
        return array_map(
            static fn (Row $row): TownReading => new TownReading(
                CountryCode::fromTrusted($row->text('country')),
                Times::read($row->textOrNull('read_at')),
                Times::read($row->textOrNull('failed_at')),
            ),
            $this->database->rows('SELECT country, ' . Times::column('read_at') . ', ' . Times::column('failed_at')
                . ' FROM town_readings ORDER BY country'),
        );
    }

    public function keep(CountryCode $country, iterable $towns, DateTimeImmutable $readAt): int
    {
        // all of them are read before anything changes; written down they are small enough to hold
        $rows = [];
        foreach ($towns as $border) {
            $rows[$border->town->id->asString()] = json_encode(self::row($border));
        }
        ksort($rows);
        $code = $country->asString();
        $statements = [
            [
                'INSERT INTO town_readings (country, read_at, version)'
                . ' VALUES (:country, CAST(:read AS timestamptz), :version) ON CONFLICT (country)'
                . ' DO UPDATE SET read_at = EXCLUDED.read_at, version = EXCLUDED.version, failed_at = NULL',
                ['country' => $code, 'read' => Times::write($readAt), 'version' => hash('xxh128', implode($rows))],
            ],
            ['DELETE FROM towns WHERE country = :country', ['country' => $code]],
        ];
        foreach (array_chunk($rows, self::AT_ONCE) as $some) {
            $statements[] = [
                // a town of two countries, by a mistake on the map, stays the one's that had it first
                'INSERT INTO towns SELECT * FROM jsonb_populate_recordset(NULL::towns, CAST(:towns AS jsonb))'
                . ' ON CONFLICT (id) DO NOTHING',
                ['towns' => '[' . implode(',', $some) . ']'],
            ];
        }
        $this->database->change($statements);

        return count($rows);
    }

    public function failed(CountryCode $country, DateTimeImmutable $at): void
    {
        $this->database->change([[
            'INSERT INTO town_readings (country, failed_at) VALUES (:country, CAST(:at AS timestamptz))'
            . ' ON CONFLICT (country) DO UPDATE SET failed_at = EXCLUDED.failed_at',
            ['country' => $country->asString(), 'at' => Times::write($at)],
        ]]);
    }

    public function version(): string
    {
        return $this->database->rows(
            "SELECT COALESCE(string_agg(version, ' ' ORDER BY country), '') AS version"
            . ' FROM town_readings WHERE read_at IS NOT NULL',
        )[0]->text('version');
    }

    public function counts(): array
    {
        $counts = [];
        $rows = $this->database->rows(
            'SELECT d.country, t.region, COUNT(t.id) AS towns FROM town_readings d'
            . ' LEFT JOIN towns t ON t.country = d.country WHERE d.read_at IS NOT NULL GROUP BY d.country, t.region',
        );
        foreach ($rows as $row) {
            $counts[$row->text('country')] ??= [];
            if ($row->textOrNull('region') !== null) {
                $counts[$row->text('country')][$row->text('region')] = $row->number('towns');
            }
        }

        return $counts;
    }

    public function in(PlaceId $region): array
    {
        return array_map(self::town(...), $this->database->rows(
            self::TOWN . self::FROM . ' WHERE t.region = :region' . self::BY_NAME,
            ['region' => $region->asString()],
        ));
    }

    public function of(array $ids): array
    {
        return array_map(self::town(...), $this->database->rows(
            self::TOWN . self::FROM . ' WHERE t.id IN (SELECT jsonb_array_elements_text(CAST(:ids AS jsonb)))'
            . self::BY_NAME,
            ['ids' => self::ids($ids)],
        ));
    }

    public function cities(): array
    {
        $cities = [];
        foreach ($this->database->rows('SELECT id FROM towns WHERE id = region') as $row) {
            $cities[$row->text('id')] = true;
        }

        return $cities;
    }

    public function near(Area $area): array
    {
        return array_map(
            static function (Row $row): TownBorder {
                $latitude = $row->decimalOrNull('latitude');
                $longitude = $row->decimalOrNull('longitude');

                return new TownBorder(
                    self::town($row),
                    $latitude === null || $longitude === null ? null : [$latitude, $longitude],
                    Outline::fromTrusted($row->texts('outline')),
                );
            },
            $this->database->rows(
                self::TOWN . ', t.latitude, t.longitude, t.outline::text AS outline' . self::FROM
                . ' WHERE t.area && CAST(:area AS box)' . self::BY_NAME,
                ['area' => self::box($area)],
            ),
        );
    }

    public function shapes(array $ids): array
    {
        $shapes = [];
        $rows = $this->database->rows(
            'SELECT id, outline::text AS outline FROM towns'
            . ' WHERE id IN (SELECT jsonb_array_elements_text(CAST(:ids AS jsonb)))',
            ['ids' => self::ids($ids)],
        );
        foreach ($rows as $row) {
            $shapes[$row->text('id')] = $row->texts('outline');
        }

        return $shapes;
    }

    /** @return array<string, mixed> */
    private static function row(TownBorder $border): array
    {
        return [
            'id' => $border->town->id->asString(),
            'country' => $border->town->region->country->asString(),
            'region' => $border->town->region->id->asString(),
            'name' => $border->town->name,
            'latitude' => $border->center[0] ?? null,
            'longitude' => $border->center[1] ?? null,
            'outline' => $border->outline->encoded(),
            'area' => self::box($border->outline->area()),
        ];
    }

    private static function town(Row $row): Town
    {
        return new Town(
            PlaceId::fromTrusted($row->text('id')),
            new Region(
                PlaceId::fromTrusted($row->text('region')),
                CountryCode::fromTrusted($row->text('country')),
                $row->text('region_name'),
            ),
            $row->text('name'),
        );
    }

    /** PostgreSQL's box: two corners, each the longitude before the latitude. */
    private static function box(Area $area): string
    {
        return "($area->east,$area->north),($area->west,$area->south)";
    }

    /** @param list<PlaceId> $ids */
    private static function ids(array $ids): string
    {
        return json_encode(array_map(static fn (PlaceId $id): string => $id->asString(), $ids));
    }
}
