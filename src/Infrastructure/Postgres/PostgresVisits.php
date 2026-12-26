<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\CountryCode;
use App\Domain\Day;
use App\Domain\DayThere;
use App\Domain\Filter;
use App\Domain\RegionId;
use App\Domain\Seen;
use App\Domain\Source;
use App\Domain\VisitedDay;
use App\Domain\Visits;

use function Safe\json_encode;

/** What was looked up in the table `seen`, what it was in in `visits`. */
final readonly class PostgresVisits implements Visits
{
    private const string ACTIVITIES = "COALESCE(jsonb_agg(s.id ORDER BY s.happened_at, s.id)"
        . " FILTER (WHERE s.source = 'activity'), '[]')::text AS activities";
    private const string FROM = ' FROM visits v JOIN seen s ON s.source = v.source AND s.id = v.seen_id';

    public function __construct(private Database $database)
    {
    }

    public function fingerprints(Source $source): array
    {
        $fingerprints = [];
        $rows = $this->database->rows(
            'SELECT id, fingerprint FROM seen WHERE source = :source',
            ['source' => $source->value],
        );
        foreach ($rows as $row) {
            $fingerprints[$row->text('id')] = $row->text('fingerprint');
        }

        return $fingerprints;
    }

    public function keep(array $seen): void
    {
        if ($seen === []) {
            return;
        }
        $traces = json_encode(array_map(static fn (Seen $one): array => [
            'source' => $one->source->value,
            'id' => $one->id,
            'fingerprint' => $one->fingerprint,
            'sport' => $one->sport,
            'happened_at' => Times::write($one->at),
            'day' => $one->day->asString(),
        ], $seen));
        $visits = [];
        foreach ($seen as $one) {
            foreach ($one->visits as $visit) {
                $visits[] = [
                    'source' => $one->source->value,
                    'seen_id' => $one->id,
                    'country' => $visit->country->asString(),
                    'region' => $visit->region?->asString(),
                ];
            }
        }
        $this->database->change([
            [
                'INSERT INTO seen SELECT * FROM jsonb_populate_recordset(NULL::seen, CAST(:traces AS jsonb))'
                . ' ON CONFLICT (source, id) DO UPDATE SET fingerprint = EXCLUDED.fingerprint,'
                . ' sport = EXCLUDED.sport, happened_at = EXCLUDED.happened_at, day = EXCLUDED.day',
                ['traces' => $traces],
            ],
            [
                'DELETE FROM visits v USING jsonb_populate_recordset(NULL::seen, CAST(:traces AS jsonb)) s'
                . ' WHERE v.source = s.source AND v.seen_id = s.id',
                ['traces' => $traces],
            ],
            [
                'INSERT INTO visits SELECT * FROM jsonb_populate_recordset(NULL::visits, CAST(:visits AS jsonb))',
                ['visits' => json_encode($visits)],
            ],
        ]);
    }

    public function forget(Source $source, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $this->database->change([[
            'DELETE FROM seen WHERE source = :source'
            . ' AND id IN (SELECT jsonb_array_elements_text(CAST(:ids AS jsonb)))',
            ['source' => $source->value, 'ids' => json_encode($ids)],
        ]]);
    }

    public function days(Filter $filter, ?CountryCode $country = null): array
    {
        [$where, $values] = self::where($filter);
        if ($country !== null) {
            $where .= ' AND v.country = :country';
            $values['country'] = $country->asString();
        }

        return array_map(
            static fn (Row $row): VisitedDay => new VisitedDay(
                CountryCode::fromTrusted($row->text('country')),
                $row->textOrNull('region') === null ? null : RegionId::fromTrusted($row->text('region')),
                Day::fromTrusted($row->text('day')),
                $row->texts('activities'),
                $row->number('photos'),
            ),
            $this->database->rows(
                'SELECT v.country, v.region, s.day::text AS day, ' . self::ACTIVITIES . ','
                . " COUNT(*) FILTER (WHERE s.source = 'photo') AS photos"
                . self::FROM . $where . ' GROUP BY v.country, v.region, s.day',
                $values,
            ),
        );
    }

    public function daysIn(RegionId $region, Filter $filter, int $first, int $offset): array
    {
        [$where, $values] = self::where($filter);

        return array_map(
            static fn (Row $row): DayThere => new DayThere(
                Day::fromTrusted($row->text('day')),
                $row->texts('activities'),
                $row->texts('photos'),
            ),
            $this->database->rows(
                'SELECT s.day::text AS day, ' . self::ACTIVITIES . ','
                . ' COALESCE(jsonb_agg(s.id ORDER BY s.happened_at, s.id)'
                . " FILTER (WHERE s.source = 'photo'), '[]')::text AS photos" . self::FROM . $where
                . ' AND v.region = :region GROUP BY s.day ORDER BY s.day DESC LIMIT :first OFFSET :offset',
                [...$values, 'region' => $region->asString(), 'first' => $first, 'offset' => $offset],
            ),
        );
    }

    public function sports(): array
    {
        $sports = [];
        $rows = $this->database->rows(
            'SELECT s.sport, COUNT(*) AS activities FROM seen s WHERE s.sport IS NOT NULL'
            . ' AND EXISTS (SELECT 1 FROM visits v WHERE v.source = s.source AND v.seen_id = s.id)'
            . ' GROUP BY s.sport ORDER BY activities DESC, s.sport',
        );
        foreach ($rows as $row) {
            $sports[$row->text('sport')] = $row->number('activities');
        }

        return $sports;
    }

    public function firstDay(): ?Day
    {
        $day = $this->database->rows('SELECT MIN(s.day)::text AS day' . self::FROM)[0]->textOrNull('day');

        return $day === null ? null : Day::fromTrusted($day);
    }

    /** @return array{string, array<string, string|int|null>} */
    private static function where(Filter $filter): array
    {
        $conditions = [];
        $values = [];
        if ($filter->source !== null) {
            $conditions[] = 's.source = :source';
            $values['source'] = $filter->source->value;
        }
        if ($filter->sports !== []) {
            // a photo has no sport, so none is left
            $conditions[] = 's.sport IN (SELECT jsonb_array_elements_text(CAST(:sports AS jsonb)))';
            $values['sports'] = json_encode($filter->sports);
        }
        if ($filter->from !== null) {
            $conditions[] = 's.day >= CAST(:from AS date)';
            $values['from'] = $filter->from->asString();
        }
        if ($filter->to !== null) {
            $conditions[] = 's.day <= CAST(:to AS date)';
            $values['to'] = $filter->to->asString();
        }

        return [' WHERE ' . implode(' AND ', $conditions ?: ['TRUE']), $values];
    }
}
