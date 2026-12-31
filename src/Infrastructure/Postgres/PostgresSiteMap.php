<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\SiteArea;
use App\Domain\SiteMap;
use App\Domain\SitePlaces;
use App\Domain\SiteState;
use App\Domain\SiteSummit;
use App\Infrastructure\Json;
use DateTimeImmutable;
use RuntimeException;
use Safe\Exceptions\JsonException;

use function Safe\json_decode;
use function Safe\json_encode;

/** The one row of the table `site_places`: there is one while the places are shown. */
final readonly class PostgresSiteMap implements SiteMap
{
    /** The number of the advisory lock held while the places are made: any, as the service has no other. */
    private const int LOCK = 8_001;

    public function __construct(private Database $database)
    {
    }

    public function state(): ?SiteState
    {
        $count = static fn (string $what): string
            => "COALESCE(jsonb_array_length(CAST(places AS jsonb) -> '$what'), 0) AS $what";
        $rows = $this->database->rows('SELECT ' . Times::column('made_at') . ', basis, '
            . $count('countries') . ', ' . $count('towns') . ', ' . $count('summits') . ' FROM site_places');

        return $rows === [] ? null : new SiteState(
            Times::read($rows[0]->textOrNull('made_at')),
            $rows[0]->text('basis'),
            $rows[0]->number('countries'),
            $rows[0]->number('towns'),
            $rows[0]->number('summits'),
        );
    }

    public function places(): ?SitePlaces
    {
        $rows = $this->database->rows('SELECT places FROM site_places WHERE places IS NOT NULL');
        if ($rows === []) {
            return null;
        }
        try {
            $places = Json::object(json_decode($rows[0]->text('places'), true));
        } catch (JsonException $exception) {
            throw new RuntimeException('The places kept for the site are not JSON', 0, $exception);
        }

        return new SitePlaces(
            array_map(self::area(...), $places->list('countries')),
            array_map(self::area(...), $places->list('regions')),
            array_map(self::area(...), $places->list('towns')),
            array_map(static fn (Json $summit): SiteSummit => new SiteSummit(
                $summit->text('name'),
                $summit->flag('isPass'),
                $summit->has('elevation') ? (int) $summit->number('elevation') : null,
                $summit->number('latitude'),
                $summit->number('longitude'),
            ), $places->list('summits')),
        );
    }

    public function show(): void
    {
        $this->database->change([['INSERT INTO site_places DEFAULT VALUES ON CONFLICT DO NOTHING', []]]);
    }

    public function hide(): void
    {
        $this->database->change([['DELETE FROM site_places', []]]);
    }

    /** A lock of the connection, not of a transaction: PostgreSQL lets go of it also when the process dies. */
    public function oneAtATime(callable $make): mixed
    {
        $this->database->rows('SELECT pg_advisory_lock(' . self::LOCK . ')');
        try {
            return $make();
        } finally {
            $this->database->rows('SELECT pg_advisory_unlock(' . self::LOCK . ')');
        }
    }

    public function keep(SitePlaces $places, string $basis, DateTimeImmutable $madeAt): void
    {
        $this->database->change([
            [
                'UPDATE site_places SET made_at = CAST(:made AS timestamptz), basis = :basis',
                ['made' => Times::write($madeAt), 'basis' => $basis],
            ],
            [
                'UPDATE site_places SET places = :places WHERE places IS DISTINCT FROM CAST(:places AS text)',
                ['places' => json_encode([
                    'countries' => array_map(self::written(...), $places->countries),
                    'regions' => array_map(self::written(...), $places->regions),
                    'towns' => array_map(self::written(...), $places->towns),
                    'summits' => array_map(static fn (SiteSummit $summit): array => [
                        'name' => $summit->name,
                        'isPass' => $summit->isPass,
                        'elevation' => $summit->elevation,
                        'latitude' => $summit->latitude,
                        'longitude' => $summit->longitude,
                    ], $places->summits),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
            ],
        ]);
    }

    /** @return array{name: string, strength: int, shape: list<string>} */
    private static function written(SiteArea $area): array
    {
        return ['name' => $area->name, 'strength' => $area->strength, 'shape' => $area->shape];
    }

    private static function area(Json $area): SiteArea
    {
        return new SiteArea($area->text('name'), (int) $area->number('strength'), $area->texts('shape'));
    }
}
