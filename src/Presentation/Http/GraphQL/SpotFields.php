<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ChangeSpot\ChangeSpot;
use App\Application\ChangeSpot\Data\SpotChange;
use App\Application\MergeSpots\Data\SpotsToMerge;
use App\Application\MergeSpots\MergeSpots;
use App\Application\RemoveSpot\Data\RemovedSpot;
use App\Application\RemoveSpot\Data\SpotToRemove;
use App\Application\RemoveSpot\RemoveSpot;
use App\Application\RemoveSpotRoute\Data\RouteToRemove;
use App\Application\RemoveSpotRoute\RemoveSpotRoute;
use App\Application\SaveSpot\Data\Outcome;
use App\Application\SaveSpot\Data\ReferenceToSave;
use App\Application\SaveSpot\Data\SavedSpot;
use App\Application\SaveSpot\Data\SpotToSave;
use App\Application\SaveSpot\SaveSpot;
use App\Application\SearchMap\Data\MapQuery;
use App\Application\SearchMap\Data\PlaceFound;
use App\Application\SearchMap\Data\PlacesFound;
use App\Application\SearchMap\SearchMap;
use App\Application\SearchRoutes\Data\RouteQuery;
use App\Application\SearchRoutes\Data\RoutesFound;
use App\Application\SearchRoutes\SearchRoutes;
use App\Application\SetSpotRoute\Data\RouteToSet;
use App\Application\SetSpotRoute\SetSpotRoute;
use App\Application\ShowNear\Data\NearQuery;
use App\Application\ShowNear\Data\NearSpot;
use App\Application\ShowNear\ShowNear;
use App\Application\ShownSpot;
use App\Application\ShowSpots\Data\SpotsQuery;
use App\Application\ShowSpots\ShowSpots;
use App\Domain\InvalidValue;
use App\Domain\MapIsSilent;
use App\Domain\NoSuchSpot;
use App\Domain\RouteOnMap;
use App\Domain\SpotKind;
use App\Domain\SpotReference;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** The fields of the subgraph about the places the owner wants to visit, each resolved by running a use case. */
final readonly class SpotFields
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @return array<string, Closure> */
    public function resolvers(): array
    {
        return [
            'Query.spots' => fn (mixed $root, array $args): array => $this->spots(new SpotsQuery(
                been: self::flag($args, 'been'),
                country: self::text($args, 'countryCode'),
                kind: self::kind($args),
                text: self::text($args, 'text'),
                isStarred: self::flag($args, 'starred'),
            )),
            'Query.spot' => fn (mixed $root, array $args): ?array => $this->spotOf($args),
            'Query.mapPlaces' => fn (mixed $root, array $args): array => $this->mapPlaces($args),
            'Query.spotsNear' => fn (mixed $root, array $args): array => $this->near(new NearQuery(
                self::text($args, 'id') ?? '',
                self::decimal($args, 'withinMeters') ?? NAN,
            )),
            'Query.mapRoutes' => fn (mixed $root, array $args): array => $this->mapRoutes($args),
            'Mutation.saveSpot' => fn (mixed $root, array $args): array => $this->save(self::input($args)),
            'Mutation.changeSpot' => fn (mixed $root, array $args): array => $this->change(self::input($args)),
            'Mutation.mergeSpots' => fn (mixed $root, array $args): array => self::changed($this->pipelines->run(
                MergeSpots::class,
                new SpotsToMerge(self::text($args, 'keep') ?? '', self::text($args, 'merge') ?? ''),
            ), []),
            'Mutation.setSpotRoute' => fn (mixed $root, array $args): array => $this->setRoute(self::input($args)),
            'Mutation.removeSpotRoute' => fn (mixed $root, array $args): array => self::changed(
                $this->pipelines->run(RemoveSpotRoute::class, new RouteToRemove(self::text($args, 'id') ?? '')),
                [],
            ),
            'Mutation.removeSpot' => fn (mixed $root, array $args): array => self::removed($this->pipelines->run(
                RemoveSpot::class,
                new SpotToRemove(self::text($args, 'id') ?? ''),
            )),
        ];
    }

    /**
     * How a spot is found that another service refers to.
     *
     * @return array<string, Closure>
     */
    public function references(): array
    {
        return ['Spot' => fn (array $key): ?array => $this->spotOf($key)];
    }

    /**
     * @param array<array-key, mixed> $args
     * @return ?array<string, mixed>
     */
    private function spotOf(array $args): ?array
    {
        return $this->spots(new SpotsQuery(id: self::text($args, 'id') ?? ''))[0] ?? null;
    }

    /** @return list<array<string, mixed>> */
    private function spots(SpotsQuery $query): array
    {
        $shown = $this->pipelines->run(ShowSpots::class, $query);

        return match (true) {
            $shown instanceof InvalidValue => throw new RuntimeException("$shown->field: $shown->message"),
            $shown instanceof BrokenPipe => throw self::failure($shown),
            default => array_map(self::spot(...), $shown->spots),
        };
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array{places: list<array<string, mixed>>, userErrors: list<array<string, mixed>>}
     */
    private function mapPlaces(array $args): array
    {
        $found = $this->pipelines->run(
            SearchMap::class,
            new MapQuery(self::text($args, 'query') ?? '', self::text($args, 'countryCode')),
        );

        return match (true) {
            $found instanceof BrokenPipe => throw self::failure($found),
            $found instanceof InvalidValue => ['places' => [], 'userErrors' => [self::invalid($found, [])]],
            $found instanceof MapIsSilent => ['places' => [], 'userErrors' => [self::silent(['query'])]],
            $found instanceof PlacesFound => [
                'places' => array_map(static fn (PlaceFound $place): array => [
                    'mapId' => $place->place->id->asString(),
                    'name' => $place->place->name,
                    'fullName' => $place->place->fullName,
                    'type' => $place->place->type,
                    'latitude' => $place->place->position->latitude,
                    'longitude' => $place->place->position->longitude,
                    'countryCode' => $place->place->country?->asString(),
                    'savedAs' => $place->savedAs === null ? null : self::spot($place->savedAs),
                ], $found->places),
                'userErrors' => [],
            ],
        };
    }

    /** @return list<array<string, mixed>> */
    private function near(NearQuery $query): array
    {
        $near = $this->pipelines->run(ShowNear::class, $query);

        return match (true) {
            $near instanceof InvalidValue => throw new RuntimeException("$near->field: $near->message"),
            $near instanceof BrokenPipe => throw self::failure($near),
            default => array_map(static fn (NearSpot $spot): array => [
                'spot' => self::spot($spot->spot),
                'meters' => $spot->near->meters,
                'alongMeters' => $spot->near->along,
                'alongSpotMeters' => $spot->near->alongOther,
            ], $near->spots),
        };
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array{routes: list<array<string, mixed>>, userErrors: list<array<string, mixed>>}
     */
    private function mapRoutes(array $args): array
    {
        $found = $this->pipelines->run(
            SearchRoutes::class,
            new RouteQuery(self::text($args, 'query') ?? '', self::points($args, 'near') ?? []),
        );

        return match (true) {
            $found instanceof BrokenPipe => throw self::failure($found),
            $found instanceof InvalidValue => ['routes' => [], 'userErrors' => [self::invalid($found, [])]],
            $found instanceof MapIsSilent => ['routes' => [], 'userErrors' => [self::silent(['query'])]],
            $found instanceof RoutesFound => ['routes' => array_map(static fn (RouteOnMap $route): array => [
                'mapId' => $route->id->asString(),
                'name' => $route->name,
                'ref' => $route->ref,
                'type' => $route->type,
                'from' => $route->from,
                'to' => $route->to,
                'south' => $route->area->south,
                'west' => $route->area->west,
                'north' => $route->area->north,
                'east' => $route->area->east,
            ], $found->routes), 'userErrors' => []],
        };
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function setRoute(array $input): array
    {
        $result = $this->pipelines->run(SetSpotRoute::class, new RouteToSet(
            self::text($input, 'id') ?? '',
            self::texts($input, 'lines'),
            self::text($input, 'gpxUrl'),
            self::texts($input, 'mapIds'),
            self::points($input, 'stops'),
        ));

        return $result instanceof MapIsSilent
            ? ['spot' => null, 'userErrors' => [self::silent(['input', 'mapIds'])]]
            : self::changed($result, ['input']);
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function save(array $input): array
    {
        $references = [];
        foreach (is_array($input['references'] ?? null) ? $input['references'] : [] as $reference) {
            if (is_array($reference)) {
                $references[] = new ReferenceToSave(
                    self::text($reference, 'url') ?? '',
                    self::text($reference, 'title'),
                );
            }
        }
        $saved = $this->pipelines->run(SaveSpot::class, new SpotToSave(
            self::text($input, 'name') ?? '',
            self::kind($input) ?? SpotKind::Other,
            self::decimal($input, 'latitude') ?? NAN,
            self::decimal($input, 'longitude') ?? NAN,
            self::text($input, 'mapId'),
            self::text($input, 'countryCode'),
            self::text($input, 'note'),
            $references,
            self::text($input, 'addTo'),
            self::flag($input, 'isAnother') ?? false,
            self::flag($input, 'isStarred') ?? false,
        ));

        return match (true) {
            $saved instanceof BrokenPipe => throw self::failure($saved),
            $saved instanceof SavedSpot => [
                'outcome' => match ($saved->outcome) {
                    Outcome::Created => 'CREATED',
                    Outcome::Added => 'ADDED',
                    Outcome::Unchanged => 'UNCHANGED',
                    Outcome::Similar => 'SIMILAR',
                },
                'spot' => $saved->spot === null ? null : self::spot($saved->spot),
                'similar' => array_map(self::spot(...), $saved->similar),
                'userErrors' => [],
            ],
            default => [
                'outcome' => 'REFUSED',
                'spot' => null,
                'similar' => [],
                'userErrors' => [self::refusal($saved, ['input'])],
            ],
        };
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function change(array $input): array
    {
        $remove = is_array($input['removeReferences'] ?? null) ? $input['removeReferences'] : [];

        return self::changed($this->pipelines->run(ChangeSpot::class, new SpotChange(
            self::text($input, 'id') ?? '',
            self::text($input, 'name'),
            self::kind($input),
            self::decimal($input, 'latitude'),
            self::decimal($input, 'longitude'),
            self::text($input, 'note'),
            self::flag($input, 'been'),
            self::flag($input, 'isStarred'),
            array_values(array_filter($remove, is_string(...))),
        )), ['input']);
    }

    /**
     * @param list<string> $path where the values stand in the arguments
     * @return array<string, mixed>
     */
    private static function changed(ShownSpot|InvalidValue|NoSuchSpot|BrokenPipe $result, array $path): array
    {
        return match (true) {
            $result instanceof BrokenPipe => throw self::failure($result),
            $result instanceof ShownSpot => ['spot' => self::spot($result), 'userErrors' => []],
            default => ['spot' => null, 'userErrors' => [self::refusal($result, $path)]],
        };
    }

    /** @return array<string, mixed> */
    private static function removed(RemovedSpot|NoSuchSpot|BrokenPipe $result): array
    {
        return match (true) {
            $result instanceof BrokenPipe => throw self::failure($result),
            $result instanceof RemovedSpot => ['removedId' => $result->id->asString(), 'userErrors' => []],
            default => ['removedId' => null, 'userErrors' => [self::refusal($result, [])]],
        };
    }

    /** @return array<string, mixed> */
    private static function spot(ShownSpot $shown): array
    {
        $spot = $shown->spot;

        return [
            'id' => $spot->id->asString(),
            'name' => $spot->name->asString(),
            'kind' => strtoupper($spot->kind->value),
            'latitude' => $spot->position->latitude,
            'longitude' => $spot->position->longitude,
            'mapId' => $spot->mapId?->asString(),
            'countryCode' => $spot->country?->asString(),
            'countryName' => $shown->country,
            'note' => $spot->note?->asString(),
            'been' => $spot->been,
            'isStarred' => $spot->isStarred,
            'references' => array_map(static fn (SpotReference $reference): array => [
                'id' => $reference->id->asString(),
                'url' => $reference->address->asString(),
                'title' => $reference->title,
                'site' => $reference->address->site(),
                'addedAt' => self::time($reference->addedAt),
            ], $spot->references),
            'route' => $spot->route === null ? null : [
                'isExact' => $spot->route->isExact,
                'meters' => $spot->route->meters,
                'lines' => $spot->route->lines,
            ],
            'savedAt' => self::time($spot->savedAt),
        ];
    }

    /**
     * @param list<string> $path
     * @return array{path: list<string>, code: string, message: string}
     */
    private static function refusal(InvalidValue|NoSuchSpot $why, array $path): array
    {
        return $why instanceof InvalidValue
            ? self::invalid($why, $path)
            : self::error([...$path, $why->field], 'NOT_FOUND', 'There is no such spot.');
    }

    /**
     * @param list<string> $path
     * @return array{path: list<string>, code: string, message: string}
     */
    private static function invalid(InvalidValue $why, array $path): array
    {
        return self::error([...$path, ...explode('.', $why->field)], $why->code, $why->message);
    }

    /**
     * @param list<string> $path
     * @return array{path: list<string>, code: string, message: string}
     */
    private static function error(array $path, string $code, string $message): array
    {
        return ['path' => $path, 'code' => $code, 'message' => $message];
    }

    /**
     * @param list<string> $path
     * @return array{path: list<string>, code: string, message: string}
     */
    private static function silent(array $path): array
    {
        return self::error($path, 'UNAVAILABLE', 'OpenStreetMap did not answer. Try again later.');
    }

    private static function failure(BrokenPipe $why): RuntimeException
    {
        return new RuntimeException('The spots could not be read or changed', 0, $why->exception);
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array<array-key, mixed>
     */
    private static function input(array $args): array
    {
        return is_array($args['input'] ?? null) ? $args['input'] : [];
    }

    /** @param array<array-key, mixed> $args */
    private static function text(array $args, string $name): ?string
    {
        return is_string($args[$name] ?? null) ? $args[$name] : null;
    }

    /**
     * @param array<array-key, mixed> $args
     * @return ?list<string>
     */
    private static function texts(array $args, string $name): ?array
    {
        return is_array($args[$name] ?? null) ? array_values(array_filter($args[$name], is_string(...))) : null;
    }

    /**
     * @param array<array-key, mixed> $args
     * @return ?list<array{float, float}> latitudes and longitudes
     */
    private static function points(array $args, string $name): ?array
    {
        return is_array($args[$name] ?? null) ? array_map(static fn (array $point): array => [
            self::decimal($point, 'latitude') ?? NAN,
            self::decimal($point, 'longitude') ?? NAN,
        ], array_values(array_filter($args[$name], is_array(...)))) : null;
    }

    /** @param array<array-key, mixed> $args */
    private static function flag(array $args, string $name): ?bool
    {
        return is_bool($args[$name] ?? null) ? $args[$name] : null;
    }

    /** @param array<array-key, mixed> $args */
    private static function decimal(array $args, string $name): ?float
    {
        $value = $args[$name] ?? null;

        return is_float($value) || is_int($value) ? (float) $value : null;
    }

    /** @param array<array-key, mixed> $args */
    private static function kind(array $args): ?SpotKind
    {
        return SpotKind::tryFrom(strtolower(self::text($args, 'kind') ?? ''));
    }
}
