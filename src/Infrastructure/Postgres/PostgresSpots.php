<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\CountryCode;
use App\Domain\MapId;
use App\Domain\Position;
use App\Domain\Route;
use App\Domain\Spot;
use App\Domain\SpotKind;
use App\Domain\SpotName;
use App\Domain\SpotNote;
use App\Domain\SpotReference;
use App\Domain\Spots;
use App\Domain\Uuid;
use App\Domain\WebAddress;
use App\Infrastructure\RandomUuid;
use DateTimeImmutable;
use RuntimeException;

use function Safe\json_encode;

/** The spots in the tables `spots` and `spot_references`. */
final readonly class PostgresSpots implements Spots
{
    /** The number of the lock held while spots are changed: any the service has no other for. */
    private const int LOCK = 8_002;

    public function __construct(private Database $database)
    {
    }

    public function nextId(): Uuid
    {
        return RandomUuid::next();
    }

    public function all(): array
    {
        return $this->read();
    }

    public function of(Uuid $id): ?Spot
    {
        return $this->read($id)[0] ?? null;
    }

    public function oneAtATime(callable $change): mixed
    {
        return $this->database->oneAtATime(self::LOCK, $change);
    }

    public function put(Spot $spot): void
    {
        $this->database->change(self::keeping($spot));
    }

    public function putInPlaceOf(Spot $spot, Uuid $gone): void
    {
        $this->database->change([self::removal($gone), ...self::keeping($spot)]);
    }

    public function remove(Uuid $id): void
    {
        $this->database->change([self::removal($id)]);
    }

    /** @return list<Spot> */
    private function read(?Uuid $id = null): array
    {
        $values = $id === null ? [] : ['id' => $id->asString()];
        $references = [];
        $rows = $this->database->rows(
            'SELECT id, spot, address, title, ' . Times::column('added_at') . ' FROM spot_references'
            . ($id === null ? '' : ' WHERE spot = :id') . ' ORDER BY spot, position',
            $values,
        );
        foreach ($rows as $row) {
            $references[$row->text('spot')][] = new SpotReference(
                Uuid::fromTrusted($row->text('id')),
                WebAddress::fromTrusted($row->text('address')),
                $row->textOrNull('title'),
                self::time($row, 'added_at'),
            );
        }

        return array_map(
            static fn (Row $row): Spot => self::spot($row, $references[$row->text('id')] ?? []),
            $this->database->rows(
                'SELECT id, name, kind, latitude, longitude, map_id, country, note, been, is_starred, '
                . 'route_is_exact, route_meters, route_lines, ' . Times::column('saved_at')
                . ' FROM spots' . ($id === null ? '' : ' WHERE id = :id')
                . ' ORDER BY spots.saved_at DESC, id DESC',
                $values,
            ),
        );
    }

    /** @param list<SpotReference> $references */
    private static function spot(Row $row, array $references): Spot
    {
        $mapId = $row->textOrNull('map_id');
        $country = $row->textOrNull('country');
        $note = $row->textOrNull('note');

        return new Spot(
            Uuid::fromTrusted($row->text('id')),
            SpotName::fromTrusted($row->text('name')),
            SpotKind::from($row->text('kind')),
            Position::fromTrusted($row->decimal('latitude'), $row->decimal('longitude')),
            $mapId === null ? null : MapId::fromTrusted($mapId),
            $country === null ? null : CountryCode::fromTrusted($country),
            $note === null ? null : SpotNote::fromTrusted($note),
            $row->isTrue('been'),
            $row->isTrue('is_starred'),
            $references,
            self::time($row, 'saved_at'),
            self::route($row),
        );
    }

    private static function route(Row $row): ?Route
    {
        $lines = $row->textOrNull('route_lines') === null ? [] : $row->texts('route_lines');

        return $lines === []
            ? null
            : Route::fromTrusted($row->isTrue('route_is_exact'), $row->decimal('route_meters'), $lines);
    }

    /** @return list<array{string, array<string, string|int|null>}> */
    private static function keeping(Spot $spot): array
    {
        $id = $spot->id->asString();
        $statements = [
            [
                'INSERT INTO spots (id, name, kind, latitude, longitude, map_id, country, note, been, is_starred,'
                . ' saved_at, route_is_exact, route_meters, route_lines)'
                . ' VALUES (:id, :name, :kind, :latitude, :longitude, :map_id, :country, :note,'
                . ' CAST(:been AS boolean), CAST(:is_starred AS boolean), :saved_at,'
                . ' CAST(:route_is_exact AS boolean), :route_meters, :route_lines)'
                . ' ON CONFLICT (id) DO UPDATE SET name = EXCLUDED.name, kind = EXCLUDED.kind,'
                . ' latitude = EXCLUDED.latitude, longitude = EXCLUDED.longitude, map_id = EXCLUDED.map_id,'
                . ' country = EXCLUDED.country, note = EXCLUDED.note, been = EXCLUDED.been,'
                . ' is_starred = EXCLUDED.is_starred,'
                . ' route_is_exact = EXCLUDED.route_is_exact, route_meters = EXCLUDED.route_meters,'
                . ' route_lines = EXCLUDED.route_lines',
                [
                    'id' => $id,
                    'name' => $spot->name->asString(),
                    'kind' => $spot->kind->value,
                    'latitude' => (string) $spot->position->latitude,
                    'longitude' => (string) $spot->position->longitude,
                    'map_id' => $spot->mapId?->asString(),
                    'country' => $spot->country?->asString(),
                    'note' => $spot->note?->asString(),
                    'been' => $spot->been ? 'true' : 'false',
                    'is_starred' => $spot->isStarred ? 'true' : 'false',
                    'saved_at' => Times::write($spot->savedAt),
                    ...self::routeColumns($spot->route),
                ],
            ],
            ['DELETE FROM spot_references WHERE spot = :spot', ['spot' => $id]],
        ];
        foreach ($spot->references as $position => $reference) {
            $statements[] = [
                'INSERT INTO spot_references (id, spot, position, address, title, added_at)'
                . ' VALUES (:id, :spot, :position, :address, :title, :added_at)',
                [
                    'id' => $reference->id->asString(),
                    'spot' => $id,
                    'position' => $position,
                    'address' => $reference->address->asString(),
                    'title' => $reference->title,
                    'added_at' => Times::write($reference->addedAt),
                ],
            ];
        }

        return $statements;
    }

    /** @return array<string, ?string> */
    private static function routeColumns(?Route $route): array
    {
        return [
            'route_is_exact' => $route === null ? null : ($route->isExact ? 'true' : 'false'),
            'route_meters' => $route === null ? null : (string) $route->meters,
            'route_lines' => $route === null ? null : json_encode($route->lines),
        ];
    }

    /** @return array{string, array<string, string|int|null>} */
    private static function removal(Uuid $id): array
    {
        return ['DELETE FROM spots WHERE id = :id', ['id' => $id->asString()]];
    }

    private static function time(Row $row, string $column): DateTimeImmutable
    {
        return Times::read($row->textOrNull($column)) ?? throw new RuntimeException("The column $column has no time");
    }
}
