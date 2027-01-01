<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\CountryCode;
use App\Domain\Day;
use App\Domain\DayThere;
use App\Domain\Filter;
use App\Domain\MapId;
use App\Domain\Place;
use App\Domain\PlaceId;
use App\Domain\Seen;
use App\Domain\Source;
use App\Domain\SummitDay;
use App\Domain\SummitReached;
use App\Domain\SummitVisit;
use App\Domain\TownDays;
use App\Domain\TownReached;
use App\Domain\Visit;
use App\Domain\VisitedDay;
use App\Domain\Visits;

use function Safe\json_encode;

/** What was looked up in the table `seen`, what it was in in `visits`, `town_visits` and `landmark_visits`. */
final readonly class PostgresVisits implements Visits
{
    private const string ACTIVITIES = "COALESCE(jsonb_agg(s.id ORDER BY s.happened_at, s.id)"
        . " FILTER (WHERE s.source = 'activity'), '[]')::text AS activities";
    private const string PHOTOS = "COALESCE(jsonb_agg(s.id ORDER BY s.happened_at, s.id)"
        . " FILTER (WHERE s.source = 'photo'), '[]')::text AS photos";
    private const string FROM_TOWNS = ' FROM town_visits v JOIN seen s ON s.source = v.source AND s.id = v.seen_id';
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
        $visits = $towns = $summits = [];
        foreach ($seen as $one) {
            foreach ($one->visits as $visit) {
                $visits[] = [
                    'source' => $one->source->value,
                    'seen_id' => $one->id,
                    'country' => $visit->country->asString(),
                    'region' => $visit->region?->asString(),
                ];
            }
            foreach ($one->towns as $visit) {
                $towns[] = [
                    'source' => $one->source->value,
                    'seen_id' => $one->id,
                    'country' => $visit->place->country->asString(),
                    'region' => $visit->place->region?->asString(),
                    'town' => $visit->place->town?->asString(),
                    'entered_at' => Times::write($visit->enteredAt),
                    'reached_at' => Times::write($visit->reachedAt),
                ];
            }
            foreach ($one->summits as $visit) {
                $summits[] = [
                    'source' => $one->source->value,
                    'seen_id' => $one->id,
                    'layer' => 'summits',
                    'landmark' => $visit->peak->id->asString(),
                    'reached_at' => Times::write($visit->reachedAt),
                    'meters' => $visit->meters,
                ];
            }
        }
        $this->database->change([
            self::noteChange(
                'SELECT 1 FROM seen s JOIN jsonb_populate_recordset(NULL::seen, CAST(:traces AS jsonb)) n'
                . ' ON n.source = s.source AND n.id = s.id',
                ['traces' => $traces],
            ),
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
                'DELETE FROM town_visits v USING jsonb_populate_recordset(NULL::seen, CAST(:traces AS jsonb)) s'
                . ' WHERE v.source = s.source AND v.seen_id = s.id',
                ['traces' => $traces],
            ],
            [
                'DELETE FROM landmark_visits v USING jsonb_populate_recordset(NULL::seen, CAST(:traces AS jsonb)) s'
                . " WHERE v.source = s.source AND v.seen_id = s.id AND v.layer = 'summits'",
                ['traces' => $traces],
            ],
            [
                'INSERT INTO visits SELECT * FROM jsonb_populate_recordset(NULL::visits, CAST(:visits AS jsonb))',
                ['visits' => json_encode($visits)],
            ],
            [
                'INSERT INTO town_visits'
                . ' SELECT * FROM jsonb_populate_recordset(NULL::town_visits, CAST(:towns AS jsonb))',
                ['towns' => json_encode($towns)],
            ],
            [
                'INSERT INTO landmark_visits'
                . ' SELECT * FROM jsonb_populate_recordset(NULL::landmark_visits, CAST(:summits AS jsonb))',
                ['summits' => json_encode($summits)],
            ],
        ]);
    }

    public function forget(Source $source, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $these = 'FROM seen WHERE source = :source AND id IN (SELECT jsonb_array_elements_text(CAST(:ids AS jsonb)))';
        $values = ['source' => $source->value, 'ids' => json_encode($ids)];
        $this->database->change([self::noteChange("SELECT 1 $these", $values), ["DELETE $these", $values]]);
    }

    public function noteActivities(array $activities): void
    {
        $times = [];
        foreach ($activities as $activity) {
            $times[$activity->id] = [
                'id' => $activity->id,
                'started_at' => Times::write($activity->at),
                'ended_at' => Times::write($activity->endedAt),
                'off_site' => $activity->isOffSite,
                'is_virtual' => $activity->isVirtual(),
            ];
        }
        $values = ['times' => json_encode(array_values($times))];
        $given = 'jsonb_populate_recordset(NULL::activity_times, CAST(:times AS jsonb))';
        $gone = "FROM activity_times WHERE id NOT IN (SELECT id FROM $given)";
        $this->database->change([
            self::noteChange("SELECT 1 $gone", $values),
            ["DELETE $gone", $values],
            [
                // read every few minutes, and hardly ever something else: only what is gets written
                "INSERT INTO activity_times AS known SELECT * FROM $given ON CONFLICT (id) DO UPDATE"
                . ' SET started_at = EXCLUDED.started_at, ended_at = EXCLUDED.ended_at,'
                . ' off_site = EXCLUDED.off_site, is_virtual = EXCLUDED.is_virtual'
                . ' WHERE (known.started_at, known.ended_at, known.off_site, known.is_virtual) IS DISTINCT FROM'
                . ' (EXCLUDED.started_at, EXCLUDED.ended_at, EXCLUDED.off_site, EXCLUDED.is_virtual)',
                $values,
            ],
        ]);
    }

    public function keepOffSite(string $activity): void
    {
        $this->database->change([['UPDATE activity_times SET off_site = TRUE WHERE id = :id', ['id' => $activity]]]);
    }

    public function siteVersion(): string
    {
        return $this->database->rows(
            "SELECT (SELECT times FROM seen_changes) || ' ' || COALESCE(md5(string_agg("
            . "concat_ws(' ', id, off_site, is_virtual, extract(epoch FROM started_at),"
            . " extract(epoch FROM ended_at)), ',' ORDER BY id)), '') AS version FROM activity_times"
            . ' WHERE off_site OR is_virtual OR ended_at IS NULL',
        )[0]->text('version');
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
                $row->placeOrNull('region'),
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

    public function daysIn(PlaceId $region, Filter $filter, int $first, int $offset): array
    {
        return $this->page(self::FROM, 'v.region = :place', $region, $filter, $first, $offset);
    }

    public function of(Source $source, array $ids): array
    {
        $visits = [];
        $rows = $ids === [] ? [] : $this->database->rows(
            'SELECT seen_id, country, region FROM visits WHERE source = :source'
            . ' AND seen_id IN (SELECT jsonb_array_elements_text(CAST(:ids AS jsonb)))',
            ['source' => $source->value, 'ids' => json_encode($ids)],
        );
        foreach ($rows as $row) {
            $visits[$row->text('seen_id')][] = new Visit(
                CountryCode::fromTrusted($row->text('country')),
                $row->placeOrNull('region'),
            );
        }

        return $visits;
    }

    public function towns(Filter $filter, ?CountryCode $country = null): array
    {
        [$where, $values] = self::where($filter);
        if ($country !== null) {
            $where .= ' AND v.country = :country';
            $values['country'] = $country->asString();
        }

        return array_map(
            static fn (Row $row): TownDays => new TownDays(
                new Place(
                    CountryCode::fromTrusted($row->text('country')),
                    $row->placeOrNull('region'),
                    $row->placeOrNull('town'),
                ),
                $row->isTrue('reached'),
                $row->number('days'),
                $row->number('activities'),
                $row->number('photos'),
                Day::fromTrusted($row->text('first_day')),
                Day::fromTrusted($row->text('last_day')),
            ),
            $this->database->rows(
                'SELECT v.country, v.region, v.town, v.reached_at IS NOT NULL AS reached,'
                . ' COUNT(DISTINCT s.day) AS days,'
                . " COUNT(*) FILTER (WHERE s.source = 'activity') AS activities,"
                . " COUNT(*) FILTER (WHERE s.source = 'photo') AS photos,"
                . ' MIN(s.day)::text AS first_day, MAX(s.day)::text AS last_day'
                . self::FROM_TOWNS . $where
                . ' GROUP BY v.country, v.region, v.town, v.reached_at IS NOT NULL',
                $values,
            ),
        );
    }

    public function daysInTown(PlaceId $town, bool $reached, Filter $filter, int $first, int $offset): array
    {
        $isThere = 'v.town = :place AND ' . ($reached ? 'v.reached_at IS NOT NULL' : 'v.reached_at IS NULL');

        return $this->page(self::FROM_TOWNS, $isThere, $town, $filter, $first, $offset);
    }

    /**
     * @param string $isThere what a visit has to be, with the id of the place in `:place`
     * @return list<DayThere>
     */
    private function page(string $from, string $isThere, PlaceId $place, Filter $filter, int $first, int $offset): array
    {
        [$where, $values] = self::where($filter);

        return array_map(
            static fn (Row $row): DayThere => new DayThere(
                Day::fromTrusted($row->text('day')),
                $row->texts('activities'),
                $row->texts('photos'),
            ),
            $this->database->rows(
                'SELECT s.day::text AS day, ' . self::ACTIVITIES . ', ' . self::PHOTOS . $from . $where
                . " AND $isThere GROUP BY s.day ORDER BY s.day DESC LIMIT :first OFFSET :offset",
                [...$values, 'place' => $place->asString(), 'first' => $first, 'offset' => $offset],
            ),
        );
    }

    public function reached(?array $activities): array
    {
        $reached = [];
        $rows = $this->database->rows(
            'SELECT s.id, v.town, ' . Times::column('reached_at') . ', NOT EXISTS (SELECT 1 FROM town_visits e'
            . " WHERE e.source = 'activity' AND e.town = v.town AND e.reached_at < v.reached_at) AS is_first"
            . ' FROM seen s LEFT JOIN town_visits v'
            . ' ON v.source = s.source AND v.seen_id = s.id AND v.reached_at IS NOT NULL'
            . " WHERE s.source = 'activity'"
            . ($activities === null ? '' : ' AND s.id IN (SELECT jsonb_array_elements_text(CAST(:ids AS jsonb)))')
            . ' ORDER BY s.happened_at, s.id, v.entered_at, v.town',
            $activities === null ? [] : ['ids' => json_encode($activities)],
        );
        foreach ($rows as $row) {
            $id = $row->text('id');
            $reached[$id] ??= [];
            $town = $row->placeOrNull('town');
            $at = Times::read($row->textOrNull('reached_at'));
            if ($town !== null && $at !== null) {
                $reached[$id][] = new TownReached($town, $at, $row->isTrue('is_first'));
            }
        }

        return $reached;
    }

    public function summitsReached(?array $activities): array
    {
        $reached = [];
        $rows = $this->database->rows(
            'SELECT s.id AS activity, ' . PostgresPeaks::COLUMNS . ', ' . Times::column('reached_at') . ', v.meters,'
            . ' NOT EXISTS (SELECT 1 FROM landmark_visits e'
            . " WHERE e.source = 'activity' AND e.layer = v.layer AND e.landmark = v.landmark"
            . ' AND e.reached_at < v.reached_at) AS is_first FROM seen s'
            . ' LEFT JOIN (landmark_visits v JOIN landmarks l ON l.layer = v.layer AND l.id = v.landmark)'
            . " ON v.source = s.source AND v.seen_id = s.id AND v.layer = 'summits'"
            . " WHERE s.source = 'activity'"
            . ($activities === null ? '' : ' AND s.id IN (SELECT jsonb_array_elements_text(CAST(:ids AS jsonb)))')
            . ' ORDER BY s.happened_at, s.id, v.reached_at, v.landmark',
            $activities === null ? [] : ['ids' => json_encode($activities)],
        );
        foreach ($rows as $row) {
            $activity = $row->text('activity');
            $reached[$activity] ??= [];
            $at = Times::read($row->textOrNull('reached_at'));
            if ($at !== null) {
                $reached[$activity][] = new SummitReached(
                    $activity,
                    PostgresPeaks::peak($row),
                    $at,
                    $row->decimal('meters'),
                    $row->isTrue('is_first'),
                );
            }
        }

        return $reached;
    }

    public function toPeaks(Source $source, array $peaks): array
    {
        $visits = [];
        $rows = $peaks === [] ? [] : $this->database->rows(
            'SELECT v.seen_id, ' . PostgresPeaks::COLUMNS . ', ' . Times::column('reached_at') . ', v.meters'
            . ' FROM landmark_visits v JOIN landmarks l ON l.layer = v.layer AND l.id = v.landmark'
            . " WHERE v.source = :source AND v.layer = 'summits'"
            . ' AND v.landmark IN (SELECT jsonb_array_elements_text(CAST(:peaks AS jsonb)))'
            . ' ORDER BY v.seen_id, v.reached_at, v.landmark',
            [
                'source' => $source->value,
                'peaks' => json_encode(array_map(static fn (MapId $id): string => $id->asString(), $peaks)),
            ],
        );
        foreach ($rows as $row) {
            $at = Times::read($row->textOrNull('reached_at'));
            if ($at !== null) {
                $visits[$row->text('seen_id')][] = new SummitVisit(
                    PostgresPeaks::peak($row),
                    $at,
                    $row->decimal('meters'),
                );
            }
        }

        return $visits;
    }

    public function summitDays(Filter $filter): array
    {
        [$where, $values] = self::where($filter);
        $days = [];
        $rows = $this->database->rows(
            'SELECT d.id, d.kind, d.name, d.latitude, d.longitude, d.elevation, d.day, d.activities, d.photos, '
            . Times::column('reached_at') . ' FROM (SELECT ' . PostgresPeaks::COLUMNS . ','
            . ' s.day::text AS day, ' . self::ACTIVITIES . ', ' . self::PHOTOS . ', MIN(v.reached_at) AS reached_at'
            . ' FROM landmark_visits v JOIN landmarks l ON l.layer = v.layer AND l.id = v.landmark'
            . ' JOIN seen s ON s.source = v.source AND s.id = v.seen_id'
            . $where . " AND v.layer = 'summits' GROUP BY l.layer, l.id, s.day) d ORDER BY d.reached_at, d.id",
            $values,
        );
        foreach ($rows as $row) {
            $at = Times::read($row->textOrNull('reached_at'));
            if ($at !== null) {
                $day = Day::fromTrusted($row->text('day'));
                $there = new DayThere($day, $row->texts('activities'), $row->texts('photos'));
                $days[] = new SummitDay(PostgresPeaks::peak($row), $there, $at);
            }
        }

        return $days;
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

    /**
     * That something known is another one now, or gone (`siteVersion()`), noted before it is changed.
     *
     * @param string $when a query that gives a row then
     * @param array<string, string|int|null> $values
     * @return array{string, array<string, string|int|null>}
     */
    private static function noteChange(string $when, array $values): array
    {
        return ["UPDATE seen_changes SET times = times + 1 WHERE EXISTS ($when)", $values];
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
        if ($filter->siteUntil !== null) {
            // an activity that is in no list any more is in none of them; a photo is over when it is taken, or with the
            // activity it was taken during. Without an end an activity is not over, and has every later photo in it
            $until = 'CAST(:until AS timestamptz)';
            $conditions[] = "CASE WHEN s.source = 'activity' THEN EXISTS (SELECT 1 FROM activity_times t"
                . " WHERE t.id = s.id AND NOT t.off_site AND NOT t.is_virtual AND t.ended_at <= $until)"
                . " ELSE s.happened_at <= $until AND NOT EXISTS (SELECT 1 FROM activity_times t"
                . " WHERE (t.off_site OR t.ended_at IS NULL OR t.ended_at > $until)"
                . " AND tstzrange(t.started_at, t.ended_at, '[]') @> s.happened_at) END";
            $values['until'] = Times::write($filter->siteUntil);
        }

        return [' WHERE ' . implode(' AND ', $conditions ?: ['TRUE']), $values];
    }
}
