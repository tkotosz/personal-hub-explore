<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Area;
use App\Domain\CountryCode;
use App\Domain\MapId;
use App\Domain\MapReading;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\Peaks;
use App\Domain\Position;
use DateTimeImmutable;

use function Safe\json_encode;

/** The peaks and passes: the layer `summits` of the table `landmarks`, when they were read in `landmark_readings`. */
final readonly class PostgresPeaks implements Peaks
{
    public const string COLUMNS = 'l.id, l.kind, l.name, l.latitude, l.longitude, l.elevation';
    /** Rows written at once. */
    private const int AT_ONCE = 1000;

    public function __construct(private Database $database)
    {
    }

    public function readings(): array
    {
        return array_map(
            static fn (Row $row): MapReading => new MapReading(
                CountryCode::fromTrusted($row->text('country')),
                Times::read($row->textOrNull('read_at')),
                Times::read($row->textOrNull('failed_at')),
            ),
            $this->database->rows('SELECT country, ' . Times::column('read_at') . ', ' . Times::column('failed_at')
                . " FROM landmark_readings WHERE layer = 'summits' ORDER BY country"),
        );
    }

    public function keep(CountryCode $country, array $peaks, DateTimeImmutable $readAt): void
    {
        $rows = [];
        foreach ($peaks as $peak) {
            $rows[$peak->id->asString()] = json_encode([
                'layer' => 'summits',
                'id' => $peak->id->asString(),
                'kind' => $peak->kind->value,
                'name' => $peak->name,
                'latitude' => $peak->position->latitude,
                'longitude' => $peak->position->longitude,
                'elevation' => $peak->elevation,
                'gone' => false,
            ]);
        }
        ksort($rows);
        $code = $country->asString();
        $statements = [
            [
                'INSERT INTO landmark_readings (layer, country, read_at, version)'
                . " VALUES ('summits', :country, CAST(:read AS timestamptz), :version) ON CONFLICT (layer, country)"
                . ' DO UPDATE SET read_at = EXCLUDED.read_at, version = EXCLUDED.version, failed_at = NULL',
                ['country' => $code, 'read' => Times::write($readAt), 'version' => hash('xxh128', implode($rows))],
            ],
            ["DELETE FROM landmark_countries WHERE layer = 'summits' AND country = :country", ['country' => $code]],
        ];
        foreach (array_chunk($rows, self::AT_ONCE) as $some) {
            $statements[] = [
                'WITH kept AS (INSERT INTO landmarks'
                . ' SELECT * FROM jsonb_populate_recordset(NULL::landmarks, CAST(:peaks AS jsonb))'
                . ' ON CONFLICT (layer, id) DO UPDATE SET kind = EXCLUDED.kind, name = EXCLUDED.name,'
                . ' latitude = EXCLUDED.latitude, longitude = EXCLUDED.longitude, elevation = EXCLUDED.elevation,'
                . ' gone = FALSE RETURNING layer, id)'
                . ' INSERT INTO landmark_countries (layer, country, landmark) SELECT layer, :country, id FROM kept',
                ['peaks' => '[' . implode(',', $some) . ']', 'country' => $code],
            ];
        }
        $statements[] = [
            "UPDATE landmarks l SET gone = TRUE WHERE l.layer = 'summits' AND NOT l.gone AND NOT EXISTS"
            . ' (SELECT 1 FROM landmark_countries c WHERE c.layer = l.layer AND c.landmark = l.id)',
            [],
        ];
        $this->database->change($statements);
    }

    public function failed(CountryCode $country, DateTimeImmutable $at): void
    {
        $this->database->change([[
            "INSERT INTO landmark_readings (layer, country, failed_at) VALUES ('summits', :country,"
            . ' CAST(:at AS timestamptz)) ON CONFLICT (layer, country) DO UPDATE SET failed_at = EXCLUDED.failed_at',
            ['country' => $country->asString(), 'at' => Times::write($at)],
        ]]);
    }

    public function version(): string
    {
        return $this->database->rows(
            "SELECT COALESCE(string_agg(version, ' ' ORDER BY country), '') AS version"
            . " FROM landmark_readings WHERE layer = 'summits' AND read_at IS NOT NULL",
        )[0]->text('version');
    }

    public function countOf(CountryCode $country): int
    {
        return $this->database->rows(
            "SELECT COUNT(*) AS peaks FROM landmark_countries WHERE layer = 'summits' AND country = :country",
            ['country' => $country->asString()],
        )[0]->number('peaks');
    }

    public function in(CountryCode $country): array
    {
        return array_map(self::peak(...), $this->database->rows(
            'SELECT ' . self::COLUMNS . ' FROM landmark_countries c'
            . ' JOIN landmarks l ON l.layer = c.layer AND l.id = c.landmark'
            . " WHERE c.layer = 'summits' AND c.country = :country ORDER BY l.id",
            ['country' => $country->asString()],
        ));
    }

    public function near(Area $area): array
    {
        return array_map(self::peak(...), $this->database->rows(
            'SELECT ' . self::COLUMNS . " FROM landmarks l WHERE l.layer = 'summits' AND NOT l.gone"
            . ' AND l.latitude BETWEEN CAST(:south AS float8) AND CAST(:north AS float8)'
            . ' AND l.longitude BETWEEN CAST(:west AS float8) AND CAST(:east AS float8) ORDER BY l.id',
            [
                'south' => (string) $area->south,
                'north' => (string) $area->north,
                'west' => (string) $area->west,
                'east' => (string) $area->east,
            ],
        ));
    }

    public function gone(): array
    {
        return array_map(
            static fn (Row $row): MapId => MapId::fromTrusted($row->text('id')),
            $this->database->rows("SELECT id FROM landmarks WHERE layer = 'summits' AND gone ORDER BY id"),
        );
    }

    /** From a row with `COLUMNS`. */
    public static function peak(Row $row): Peak
    {
        return Peak::fromTrusted(
            MapId::fromTrusted($row->text('id')),
            PeakKind::from($row->text('kind')),
            $row->text('name'),
            $row->numberOrNull('elevation'),
            Position::fromTrusted($row->decimal('latitude'), $row->decimal('longitude')),
        );
    }
}
