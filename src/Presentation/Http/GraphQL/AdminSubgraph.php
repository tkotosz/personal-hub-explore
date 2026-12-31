<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\CountryNumbers;
use App\Application\DrawBorders\Data\BordersToDraw;
use App\Application\DrawBorders\DrawBorders;
use App\Application\FilterInput;
use App\Application\MarkPlace\Data\PlaceToMark;
use App\Application\MarkPlace\MarkPlace;
use App\Application\RegionNumbers;
use App\Application\ShowCountries\Data\CountriesQuery;
use App\Application\ShowCountries\ShowCountries;
use App\Application\ShowDays\Data\DaysQuery;
use App\Application\ShowDays\ShowDays;
use App\Application\ShowPlacesReached\Data\ActivityPlaces;
use App\Application\ShowPlacesReached\Data\PlacesReachedQuery;
use App\Application\ShowPlacesReached\ShowPlacesReached;
use App\Application\ShowRegions\Data\RegionsQuery;
use App\Application\ShowRegions\ShowRegions;
use App\Application\ShowStatus\Data\StatusQuery;
use App\Application\ShowStatus\ShowStatus;
use App\Application\ShowTowns\Data\TownsQuery;
use App\Application\ShowTowns\ShowTowns;
use App\Application\TownNumbers;
use App\Application\UnmarkPlace\Data\PlaceToUnmark;
use App\Application\UnmarkPlace\Data\Unmarked;
use App\Application\UnmarkPlace\UnmarkPlace;
use App\Domain\Country;
use App\Domain\DayThere;
use App\Domain\InvalidValue;
use App\Domain\Mark;
use App\Domain\NoSuchPlace;
use App\Domain\Presence;
use App\Domain\Source;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field that needs one
 * resolved by running a use case. Expected problems of a mutation come back as `userErrors`; a filter that is not
 * one, and a store that is down (a `BrokenPipe`), are GraphQL errors.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly SpotFields $spots,
        private readonly SummitFields $summits,
    ) {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                ...$this->spots->resolvers(),
                ...$this->summits->resolvers(),
                'Query.exploreCountries' => fn (mixed $root, array $args): array => $this->countries(
                    new CountriesQuery(self::filter($args), all: ($args['all'] ?? false) === true),
                ),
                'Query.exploreCountry' => fn (mixed $root, array $args): ?array => $this->countries(
                    new CountriesQuery(self::filter($args), code: self::text($args, 'code')),
                )[0] ?? null,
                'Query.exploreRegion' => fn (mixed $root, array $args): ?array => $this->regions(
                    RegionsQuery::region(self::text($args, 'id'), self::filter($args)),
                )[0] ?? null,
                'Query.exploreRegionBorders' => fn (mixed $root, array $args): array => $this->regionBorders($args),
                'Query.exploreTowns' => fn (mixed $root, array $args): array => $this->towns(
                    TownsQuery::seen(self::filter($args)),
                ),
                'Query.exploreTown' => fn (mixed $root, array $args): ?array => $this->towns(
                    TownsQuery::town(self::text($args, 'id'), self::filter($args)),
                )[0] ?? null,
                'Query.placesReached' => fn (mixed $root, array $args): array => $this->placesReached(
                    is_array($args['ids'] ?? null) ? array_values(array_filter($args['ids'], is_string(...))) : null,
                ),
                'Activity.towns' => fn (mixed $activity): array => $this->townsOf($activity),
                'Activity.summits' => fn (mixed $activity): array => $this->placesReached(
                    [is_array($activity) ? self::text($activity, 'id') : ''],
                )['activities'][0]['summits'] ?? [],
                'Query.exploreStatus' => fn (): array => $this->status(),
                'Mutation.markExplored' => fn (mixed $root, array $args): array => $this->mark($args),
                'Mutation.unmarkExplored' => fn (mixed $root, array $args): array => $this->marked(
                    $this->pipelines->run(UnmarkPlace::class, new PlaceToUnmark(self::text($args, 'place'))),
                    ['place'],
                ),
            ],
            // the gateway names an activity by its id; whether there is one, the service activities knows
            references: ['Activity' => static fn (array $key): array => ['id' => self::text($key, 'id')]],
        );
    }

    /** @return list<array<string, mixed>> */
    private function countries(CountriesQuery $query): array
    {
        $shown = $this->pipelines->run(ShowCountries::class, $query);
        if ($shown instanceof InvalidValue || $shown instanceof BrokenPipe) {
            throw self::failure('The countries', $shown);
        }

        return array_map(
            fn (CountryNumbers $numbers): array => $this->country($numbers, $query->filter),
            $shown->countries,
        );
    }

    /** @return array<string, mixed> */
    private function country(CountryNumbers $numbers, FilterInput $filter): array
    {
        $code = $numbers->country->code->asString();

        return [
            'code' => $code,
            'name' => $numbers->country->name,
            ...self::presence($numbers->presence),
            'regionCount' => $numbers->regions,
            'visitedRegionCount' => $numbers->visitedRegions,
            'townCount' => $numbers->towns,
            'visitedTownCount' => $numbers->visitedTowns,
            // called by GraphQL only when they are asked for
            'shape' => fn (): array => $this->borders(BordersToDraw::ofCountry($code))[$code] ?? [],
            'regions' => fn (): array => $this->regions(RegionsQuery::ofCountry($code, $filter)),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function regions(RegionsQuery $query): array
    {
        $shown = $this->pipelines->run(ShowRegions::class, $query);
        if ($shown instanceof InvalidValue || $shown instanceof BrokenPipe) {
            throw self::failure('The regions', $shown);
        }
        $shapes = null;
        $shapeOf = function (string $country, string $id) use (&$shapes): array {
            // those of a country are read at once, for the first region that is asked for its own
            $shapes ??= $this->borders(BordersToDraw::ofRegionsIn($country));

            return $shapes[$id] ?? [];
        };

        return array_map(
            fn (RegionNumbers $numbers): array => $this->region($numbers, $query->filter, $shapeOf),
            $shown->regions,
        );
    }

    /**
     * @param Closure(string, string): list<string> $shapeOf by the country's code and the region's id
     * @return array<string, mixed>
     */
    private function region(RegionNumbers $numbers, FilterInput $filter, Closure $shapeOf): array
    {
        $id = $numbers->region->id->asString();
        $country = $numbers->country->code->asString();

        return [
            'id' => $id,
            'name' => $numbers->region->name,
            'countryCode' => $country,
            'countryName' => $numbers->country->name,
            ...self::presence($numbers->presence),
            'shape' => static fn (): array => $shapeOf($country, $id),
            'townCount' => $numbers->towns,
            'visitedTownCount' => $numbers->visitedTowns,
            'towns' => fn (): array => $this->towns(TownsQuery::ofRegion($id, $filter)),
            'days' => fn (mixed $root, array $args): array => $this->days(DaysQuery::inRegion(
                $id,
                $filter,
                self::number($args, 'first') ?? 0,
                self::number($args, 'offset') ?? 0,
            )),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function towns(TownsQuery $query): array
    {
        $shown = $this->pipelines->run(ShowTowns::class, $query);
        if ($shown instanceof InvalidValue || $shown instanceof BrokenPipe) {
            throw self::failure('The towns', $shown);
        }
        $shapes = null;
        $shapeOf = function (string $id) use (&$shapes, $shown): array {
            // those of all of them are read at once, for the first town that is asked for its own
            $shapes ??= $this->borders(BordersToDraw::ofTowns(array_map(
                static fn (TownNumbers $numbers): string => $numbers->town->id->asString(),
                $shown->towns,
            )));

            return $shapes[$id] ?? [];
        };

        return array_map(
            fn (TownNumbers $numbers): array => $this->town($numbers, $query->filter, $shapeOf),
            $shown->towns,
        );
    }

    /**
     * @param Closure(string): list<string> $shapeOf by the town's id
     * @return array<string, mixed>
     */
    private function town(TownNumbers $numbers, FilterInput $filter, Closure $shapeOf): array
    {
        $id = $numbers->town->id->asString();
        $region = $numbers->town->region;

        return [
            'id' => $id,
            'name' => $numbers->town->name,
            'countryCode' => $region->country->asString(),
            'countryName' => $numbers->country->name,
            'regionId' => $region->id->asString(),
            'regionName' => $region->name,
            ...self::presence($numbers->presence),
            'passed' => $numbers->presence->isPassed(),
            'shape' => static fn (): array => $shapeOf($id),
            'days' => fn (mixed $root, array $args): array => $this->days(DaysQuery::inTown(
                $id,
                $filter,
                self::number($args, 'first') ?? 0,
                self::number($args, 'offset') ?? 0,
            )),
        ];
    }

    /** @return array<string, mixed> */
    private function days(DaysQuery $query): array
    {
        $shown = $this->pipelines->run(ShowDays::class, $query);
        if ($shown instanceof InvalidValue || $shown instanceof NoSuchPlace || $shown instanceof BrokenPipe) {
            throw self::failure('The days', $shown);
        }

        return [
            'nodes' => array_map(static fn (DayThere $day): array => [
                'day' => $day->day->asString(),
                'activities' => array_map(static fn (string $id): array => ['id' => $id], $day->activities),
                'photoCount' => count($day->photos),
                'photoIds' => static fn (mixed $root, array $args): array => array_slice(
                    $day->photos,
                    0,
                    max(0, self::number($args, 'first') ?? 0),
                ),
            ], $shown->days),
            'totalCount' => $shown->total,
        ];
    }

    /**
     * @param array<array-key, mixed> $args
     * @return list<array{id: string, shape: list<string>}>
     */
    private function regionBorders(array $args): array
    {
        $ids = is_array($args['ids'] ?? null) ? array_values(array_filter($args['ids'], is_string(...))) : [];
        $shapes = $this->borders(BordersToDraw::ofRegions($ids));

        return array_map(
            static fn (string $id, array $shape): array => ['id' => $id, 'shape' => $shape],
            array_keys($shapes),
            array_values($shapes),
        );
    }

    /** @return array<string, list<string>> */
    private function borders(BordersToDraw $query): array
    {
        $drawn = $this->pipelines->run(DrawBorders::class, $query);

        return $drawn instanceof BrokenPipe ? throw self::failure('The borders', $drawn) : $drawn->shapes;
    }

    /**
     * @param ?list<string> $activities
     * @return array{isCurrent: bool, activities: list<array{
     *     id: string,
     *     towns: list<array<string, mixed>>,
     *     summits: list<array<string, mixed>>,
     * }>}
     */
    private function placesReached(?array $activities): array
    {
        $shown = $this->pipelines->run(ShowPlacesReached::class, new PlacesReachedQuery($activities));
        if ($shown instanceof BrokenPipe) {
            throw self::failure('The places reached', $shown);
        }

        return ['isCurrent' => $shown->isCurrent, 'activities' => array_map(
            fn (string $id, ActivityPlaces $places): array => ['id' => $id, 'towns' => array_map(
                static fn (array $one): array => [
                    'town' => [
                        'id' => $one[1]->id->asString(),
                        'name' => $one[1]->name,
                        'country' => $one[1]->region->country->asString(),
                    ],
                    'enteredAt' => self::time($one[0]->at),
                    'isFirst' => $one[0]->isFirst,
                ],
                $places->towns,
            ), 'summits' => $this->summits->reached($places->summits)],
            array_keys($shown->activities),
            array_values($shown->activities),
        )];
    }

    /** @return list<array<string, mixed>> in the order it came near their centers */
    private function townsOf(mixed $activity): array
    {
        $id = is_array($activity) ? self::text($activity, 'id') : '';
        $towns = $this->placesReached([$id])['activities'][0]['towns'] ?? [];
        usort($towns, static fn (array $a, array $b): int => $a['enteredAt'] <=> $b['enteredAt']);

        return $towns;
    }

    /** @return array<string, mixed> */
    private function status(): array
    {
        $status = $this->pipelines->run(ShowStatus::class, new StatusQuery());
        if ($status instanceof BrokenPipe) {
            throw self::failure('The status', $status);
        }

        return [
            'activitiesReadAt' => self::time($status->activities->readAt),
            'photosReadAt' => self::time($status->photos->readAt),
            'waitingFor' => array_map(static fn (Country $country): string => $country->name, $status->waitingFor),
            'waitingForTowns' => array_map(
                static fn (Country $country): string => $country->name,
                $status->waitingForTowns,
            ),
            'waitingForSummits' => array_map(
                static fn (Country $country): string => $country->name,
                $status->waitingForSummits,
            ),
            'problem' => $status->problem,
            'firstDay' => $status->firstDay?->asString(),
            'sports' => array_map(
                static fn (string $sport, int $count): array => ['sport' => $sport, 'activityCount' => $count],
                array_keys($status->sports),
                array_values($status->sports),
            ),
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function mark(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];

        return $this->marked($this->pipelines->run(MarkPlace::class, new PlaceToMark(
            self::text($input, 'place'),
            ($input['been'] ?? true) === true,
            self::number($input, 'year'),
        )), ['input', 'place']);
    }

    /**
     * The country after a mark in it changed, or why it did not.
     *
     * @param list<string> $place where the place stands in the arguments
     * @return array<string, mixed>
     */
    private function marked(Mark|Unmarked|InvalidValue|NoSuchPlace|BrokenPipe $result, array $place): array
    {
        if ($result instanceof BrokenPipe) {
            throw self::failure('The mark', $result);
        }

        return match (true) {
            $result instanceof NoSuchPlace => self::refused($place, 'NOT_FOUND', 'There is no such place.'),
            $result instanceof InvalidValue => self::refused(
                ['input', $result->field],
                $result->code,
                $result->message,
            ),
            default => [
                'country' => $this->countries(new CountriesQuery(
                    new FilterInput(),
                    code: ($result instanceof Mark ? $result->place : $result)->country->asString(),
                ))[0] ?? null,
                'userErrors' => [],
            ],
        };
    }

    /**
     * @param list<string> $path
     * @return array<string, mixed>
     */
    private static function refused(array $path, string $code, string $message): array
    {
        return ['country' => null, 'userErrors' => [['path' => $path, 'code' => $code, 'message' => $message]]];
    }

    /** @return array<string, mixed> */
    private static function presence(Presence $presence): array
    {
        return [
            'visited' => $presence->visited,
            'dayCount' => $presence->days,
            'activityCount' => $presence->activities,
            'photoCount' => $presence->photos,
            'firstDay' => $presence->firstDay?->asString(),
            'lastDay' => $presence->lastDay?->asString(),
            'mark' => $presence->mark === null ? null : [
                'been' => $presence->mark->been,
                'year' => $presence->mark->year?->year,
            ],
        ];
    }

    private static function failure(string $what, InvalidValue|NoSuchPlace|BrokenPipe $why): RuntimeException
    {
        return match (true) {
            $why instanceof InvalidValue => new RuntimeException("filter.$why->field: $why->message"),
            $why instanceof BrokenPipe => new RuntimeException("$what could not be read", 0, $why->exception),
            default => new RuntimeException('There is no such place'),
        };
    }

    /** @param array<array-key, mixed> $args */
    private static function filter(array $args): FilterInput
    {
        $filter = is_array($args['filter'] ?? null) ? $args['filter'] : [];
        $sports = is_array($filter['sports'] ?? null) ? $filter['sports'] : [];

        return new FilterInput(
            match ($filter['source'] ?? null) {
                'ACTIVITIES' => Source::Activity,
                'PHOTOS' => Source::Photo,
                default => null,
            },
            array_values(array_filter($sports, is_string(...))),
            is_string($filter['from'] ?? null) ? $filter['from'] : null,
            is_string($filter['to'] ?? null) ? $filter['to'] : null,
        );
    }

    private static function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /** @param array<array-key, mixed> $args */
    private static function text(array $args, string $name): string
    {
        return is_string($args[$name] ?? null) ? $args[$name] : '';
    }

    /** @param array<array-key, mixed> $args */
    private static function number(array $args, string $name): ?int
    {
        return is_int($args[$name] ?? null) ? $args[$name] : null;
    }
}
