<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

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
use App\Application\ShowNear\Data\NearSpots;
use App\Application\ShowNear\ShowNear;
use App\Application\ShownSpot;
use App\Application\ShowSpots\Data\ShownSpots;
use App\Application\ShowSpots\Data\SpotsQuery;
use App\Application\ShowSpots\ShowSpots;
use App\Domain\Area;
use App\Domain\CountryCode;
use App\Domain\FoundOnMap;
use App\Domain\InvalidValue;
use App\Domain\MapId;
use App\Domain\MapIsSilent;
use App\Domain\Near;
use App\Domain\NoSuchSpot;
use App\Domain\Position;
use App\Domain\Route;
use App\Domain\RouteOnMap;
use App\Domain\Spot;
use App\Domain\SpotKind;
use App\Domain\SpotName;
use App\Domain\SpotNote;
use App\Domain\SpotReference;
use App\Domain\Uuid;
use App\Domain\WebAddress;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The fields about the places to visit, stand-ins in place of their use cases: the translation both ways. */
final class SpotFieldsTest extends TestCase
{
    private const string ID = '0198c2a0-0000-4000-8000-000000000001';
    private const string REFERENCE = '0198c2a0-0000-4000-8000-000000000002';

    private const string ALL = '{ id name kind latitude longitude mapId countryCode countryName note been isStarred '
        . 'savedAt references { id url title site addedAt } route { isExact meters lines } }';
    private const string SAVE = 'mutation($input: SaveSpotInput!) { saveSpot(input: $input) '
        . '{ outcome spot { id } similar { id } userErrors { path code } } }';
    private const string CHANGE = 'mutation($input: ChangeSpotInput!) { changeSpot(input: $input) '
        . '{ spot { id } userErrors { path code } } }';
    private const string SET_ROUTE = 'mutation($input: SetSpotRouteInput!) { setSpotRoute(input: $input) '
        . '{ spot { id } userErrors { path code } } }';

    public function testTheSpots(): void
    {
        $route = Route::fromTrusted(true, 111_195.5, ['_fbeA_ibaC~lkRg@']);
        $show = StandIn::giving(new ShownSpots([self::spot($route)]));

        $answer = self::ask(
            '{ spots(been: false, countryCode: "XW", kind: WATERFALL, text: "falls", starred: true) '
                . self::ALL . ' }',
            [ShowSpots::class => $show],
        );

        self::assertEquals(new SpotsQuery(null, false, 'XW', SpotKind::Waterfall, 'falls', true), $show->received());
        self::assertSame(['data' => ['spots' => [[
            'id' => self::ID,
            'name' => 'Silver Falls',
            'kind' => 'WATERFALL',
            'latitude' => 11.5,
            'longitude' => 21.25,
            'mapId' => 'way/1',
            'countryCode' => 'XW',
            'countryName' => 'Westland',
            'note' => 'Go in spring',
            'been' => true,
            'isStarred' => true,
            'savedAt' => '2026-05-10T12:00:00.000Z',
            'references' => [[
                'id' => self::REFERENCE,
                'url' => 'https://www.tiktok.com/@somebody/video/1',
                'title' => 'Ten places',
                'site' => 'tiktok',
                'addedAt' => '2026-05-10T12:00:00.000Z',
            ]],
            'route' => ['isExact' => true, 'meters' => 111195.5, 'lines' => ['_fbeA_ibaC~lkRg@']],
        ]]]], $answer);
    }

    public function testEverySpotAndNoSpot(): void
    {
        $show = StandIn::giving(new ShownSpots([]));

        self::assertSame(
            ['data' => ['spot' => ['route' => null]]],
            self::ask('{ spot(id: "a") { route { meters } } }', [
                ShowSpots::class => StandIn::giving(new ShownSpots([self::spot()])),
            ]),
        );
        self::assertSame(['data' => ['spots' => []]], self::ask('{ spots { id } }', [ShowSpots::class => $show]));
        self::assertEquals(new SpotsQuery(), $show->received());
        self::assertSame(
            ['data' => ['spot' => null]],
            self::ask('{ spot(id: "' . self::ID . '") { id } }', [ShowSpots::class => $show]),
        );
        self::assertEquals(new SpotsQuery(id: self::ID), $show->received());
    }

    public function testASpotOfAnotherService(): void
    {
        $query = 'query($them: [_Any!]!) { _entities(representations: $them) { ... on Spot { name } } }';
        $them = ['them' => [['__typename' => 'Spot', 'id' => self::ID]]];
        $show = StandIn::giving(new ShownSpots([self::spot()]));

        self::assertSame(
            ['data' => ['_entities' => [['name' => 'Silver Falls']]]],
            self::ask($query, [ShowSpots::class => $show], $them),
        );
        self::assertEquals(new SpotsQuery(id: self::ID), $show->received());
        self::assertSame(
            ['data' => ['_entities' => [null]]],
            self::ask($query, [ShowSpots::class => StandIn::giving(new ShownSpots([]))], $them),
            'one that is gone',
        );
    }

    public function testAPlaceLookedUp(): void
    {
        $search = StandIn::giving(new PlacesFound([new PlaceFound(
            new FoundOnMap(
                MapId::fromTrusted('way/1'),
                'Silver Falls',
                'Silver Falls, Westland',
                'waterfall',
                Position::fromTrusted(11.5, 21.25),
                CountryCode::fromTrusted('XW'),
            ),
            self::spot(),
        )]));

        $answer = self::ask('{ mapPlaces(query: "falls", countryCode: "XW") { places { mapId name fullName type '
            . 'latitude longitude countryCode savedAs { id } } userErrors { code } } }', [SearchMap::class => $search]);

        self::assertEquals(new MapQuery('falls', 'XW'), $search->received());
        self::assertSame(['data' => ['mapPlaces' => ['places' => [[
            'mapId' => 'way/1',
            'name' => 'Silver Falls',
            'fullName' => 'Silver Falls, Westland',
            'type' => 'waterfall',
            'latitude' => 11.5,
            'longitude' => 21.25,
            'countryCode' => 'XW',
            'savedAs' => ['id' => self::ID],
        ]], 'userErrors' => []]]], $answer);
    }

    /** @return iterable<string, array{DomainError, string, string}> */
    public static function noPlaces(): iterable
    {
        yield 'no answer' => [new MapIsSilent(), 'query', 'UNAVAILABLE'];
        yield 'no words' => [new InvalidValue('query', 'INVALID', 'No.'), 'query', 'INVALID'];
    }

    #[DataProvider('noPlaces')]
    public function testNothingLookedUp(DomainError $error, string $field, string $code): void
    {
        self::assertSame(
            ['data' => ['mapPlaces' => [
                'places' => [],
                'userErrors' => [['path' => [$field], 'code' => $code]],
            ]]],
            self::ask(
                '{ mapPlaces(query: "falls") { places { name } userErrors { path code } } }',
                [SearchMap::class => StandIn::giving($error)],
            ),
        );
    }

    public function testASpotSaved(): void
    {
        $save = StandIn::giving(new SavedSpot(Outcome::Created, self::spot()));

        $answer = self::ask(self::SAVE, [SaveSpot::class => $save], ['input' => [
            'name' => 'Silver Falls',
            'kind' => 'WATERFALL',
            'latitude' => 11.5,
            'longitude' => 21,
            'mapId' => 'way/1',
            'countryCode' => 'XW',
            'note' => 'Go in spring',
            'references' => [['url' => 'https://example.com/1', 'title' => 'One'], ['url' => 'https://example.com/2']],
            'addTo' => self::ID,
            'isAnother' => true,
            'isStarred' => true,
        ]]);

        self::assertEquals(new SpotToSave(
            'Silver Falls',
            SpotKind::Waterfall,
            11.5,
            21.0,
            'way/1',
            'XW',
            'Go in spring',
            [new ReferenceToSave('https://example.com/1', 'One'), new ReferenceToSave('https://example.com/2')],
            self::ID,
            true,
            true,
        ), $save->received());
        self::assertSame(['data' => ['saveSpot' => [
            'outcome' => 'CREATED',
            'spot' => ['id' => self::ID],
            'similar' => [],
            'userErrors' => [],
        ]]], $answer);
    }

    /** @return iterable<string, array{SavedSpot|DomainError, array<string, mixed>}> */
    public static function outcomes(): iterable
    {
        $spot = ['id' => self::ID];
        yield 'added' => [
            new SavedSpot(Outcome::Added, self::spot()),
            ['outcome' => 'ADDED', 'spot' => $spot, 'similar' => [], 'userErrors' => []],
        ];
        yield 'unchanged' => [
            new SavedSpot(Outcome::Unchanged, self::spot()),
            ['outcome' => 'UNCHANGED', 'spot' => $spot, 'similar' => [], 'userErrors' => []],
        ];
        yield 'similar' => [
            new SavedSpot(Outcome::Similar, null, [self::spot()]),
            ['outcome' => 'SIMILAR', 'spot' => null, 'similar' => [$spot], 'userErrors' => []],
        ];
        yield 'refused' => [
            new InvalidValue('references.0.url', 'INVALID', 'No.'),
            ['outcome' => 'REFUSED', 'spot' => null, 'similar' => [], 'userErrors' => [
                ['path' => ['input', 'references', '0', 'url'], 'code' => 'INVALID'],
            ]],
        ];
        yield 'added to nothing' => [
            new NoSuchSpot('addTo'),
            ['outcome' => 'REFUSED', 'spot' => null, 'similar' => [], 'userErrors' => [
                ['path' => ['input', 'addTo'], 'code' => 'NOT_FOUND'],
            ]],
        ];
    }

    /** @param array<string, mixed> $wanted */
    #[DataProvider('outcomes')]
    public function testWhatCameOfSaving(SavedSpot|DomainError $result, array $wanted): void
    {
        $save = StandIn::giving($result);

        self::assertSame(['data' => ['saveSpot' => $wanted]], self::ask(self::SAVE, [SaveSpot::class => $save], [
            'input' => ['name' => 'Silver Falls', 'latitude' => 11.5, 'longitude' => 21.0],
        ]));
        self::assertEquals(new SpotToSave('Silver Falls', SpotKind::Other, 11.5, 21.0), $save->received());
    }

    public function testASpotChanged(): void
    {
        $change = StandIn::giving(self::spot());
        $answer = ['data' => ['changeSpot' => ['spot' => ['id' => self::ID], 'userErrors' => []]]];

        self::assertSame($answer, self::ask(self::CHANGE, [ChangeSpot::class => $change], ['input' => [
            'id' => self::ID,
            'name' => 'Falls',
            'kind' => 'WATER',
            'latitude' => 1.5,
            'longitude' => 2.5,
            'note' => '',
            'been' => false,
            'isStarred' => true,
            'removeReferences' => [self::REFERENCE],
        ]]));
        self::assertEquals(
            new SpotChange(self::ID, 'Falls', SpotKind::Water, 1.5, 2.5, '', false, true, [self::REFERENCE]),
            $change->received(),
        );

        self::assertSame($answer, self::ask(self::CHANGE, [ChangeSpot::class => $change], [
            'input' => ['id' => self::ID],
        ]));
        self::assertEquals(new SpotChange(self::ID), $change->received());
    }

    public function testAChangeRefused(): void
    {
        self::assertSame(
            ['data' => ['changeSpot' => [
                'spot' => null,
                'userErrors' => [['path' => ['input', 'id'], 'code' => 'NOT_FOUND']],
            ]]],
            self::ask(
                self::CHANGE,
                [ChangeSpot::class => StandIn::giving(new NoSuchSpot('id'))],
                ['input' => ['id' => 'x']],
            ),
        );
    }

    public function testARouteSet(): void
    {
        $set = StandIn::giving(self::spot());
        $answer = ['data' => ['setSpotRoute' => ['spot' => ['id' => self::ID], 'userErrors' => []]]];
        $inputs = [
            [['lines' => ['ab', 'cd']], new RouteToSet(self::ID, lines: ['ab', 'cd'])],
            [['gpxUrl' => 'https://example.com/a.gpx'], new RouteToSet(self::ID, gpxUrl: 'https://example.com/a.gpx')],
            [['mapIds' => ['relation/1']], new RouteToSet(self::ID, mapIds: ['relation/1'])],
            [
                ['stops' => [['latitude' => 1, 'longitude' => 2.5], ['latitude' => 3.5, 'longitude' => 4]]],
                new RouteToSet(self::ID, stops: [[1.0, 2.5], [3.5, 4.0]]),
            ],
        ];

        foreach ($inputs as [$input, $wanted]) {
            self::assertSame($answer, self::ask(
                self::SET_ROUTE,
                [SetSpotRoute::class => $set],
                ['input' => ['id' => self::ID, ...$input]],
            ));
            self::assertEquals($wanted, $set->received());
        }
    }

    /** @return iterable<string, array{DomainError, list<string>, string}> */
    public static function noRoutes(): iterable
    {
        yield 'no line' => [new InvalidValue('gpxUrl', 'NO_LINE', 'No.'), ['input', 'gpxUrl'], 'NO_LINE'];
        yield 'one of many' => [new InvalidValue('mapIds.1', 'INVALID', 'No.'), ['input', 'mapIds', '1'], 'INVALID'];
        yield 'no answer' => [new MapIsSilent(), ['input', 'mapIds'], 'UNAVAILABLE'];
        yield 'no spot' => [new NoSuchSpot('id'), ['input', 'id'], 'NOT_FOUND'];
    }

    /** @param list<string> $path */
    #[DataProvider('noRoutes')]
    public function testARouteRefused(DomainError $error, array $path, string $code): void
    {
        self::assertSame(
            ['data' => ['setSpotRoute' => ['spot' => null, 'userErrors' => [['path' => $path, 'code' => $code]]]]],
            self::ask(
                self::SET_ROUTE,
                [SetSpotRoute::class => StandIn::giving($error)],
                ['input' => ['id' => self::ID]],
            ),
        );
    }

    public function testARouteTakenAway(): void
    {
        $query = 'mutation { removeSpotRoute(id: "' . self::ID . '") { spot { id } userErrors { path code } } }';
        $remove = StandIn::giving(self::spot());

        self::assertSame(
            ['data' => ['removeSpotRoute' => ['spot' => ['id' => self::ID], 'userErrors' => []]]],
            self::ask($query, [RemoveSpotRoute::class => $remove]),
        );
        self::assertEquals(new RouteToRemove(self::ID), $remove->received());
        self::assertSame(
            ['data' => ['removeSpotRoute' => [
                'spot' => null,
                'userErrors' => [['path' => ['id'], 'code' => 'NOT_FOUND']],
            ]]],
            self::ask($query, [RemoveSpotRoute::class => StandIn::giving(new NoSuchSpot('id'))]),
        );
    }

    public function testTheSpotsNearOne(): void
    {
        $near = StandIn::giving(new NearSpots([
            new NearSpot(self::spot(), new Near(0.5, 1500.5, 20.5)),
            new NearSpot(self::spot(), new Near(12.5, null, null)),
        ]));
        $fields = '{ spot { id } meters alongMeters alongSpotMeters }';

        self::assertSame(['data' => ['spotsNear' => [
            ['spot' => ['id' => self::ID], 'meters' => 0.5, 'alongMeters' => 1500.5, 'alongSpotMeters' => 20.5],
            ['spot' => ['id' => self::ID], 'meters' => 12.5, 'alongMeters' => null, 'alongSpotMeters' => null],
        ]]], self::ask("{ spotsNear(id: \"a\") $fields }", [ShowNear::class => $near]));
        self::assertEquals(new NearQuery('a', 50_000.0), $near->received());

        self::ask("{ spotsNear(id: \"a\", withinMeters: 10) $fields }", [ShowNear::class => $near]);
        self::assertEquals(new NearQuery('a', 10.0), $near->received());
    }

    public function testRoutesLookedUp(): void
    {
        $search = StandIn::giving(new RoutesFound([new RouteOnMap(
            MapId::fromTrusted('relation/1'),
            'River Trail',
            'R1',
            'bicycle',
            'Northtown',
            null,
            new Area(10.5, 11.5, 20.5, 21.25),
        )]));

        self::assertSame(['data' => ['mapRoutes' => ['routes' => [[
            'mapId' => 'relation/1',
            'name' => 'River Trail',
            'ref' => 'R1',
            'type' => 'bicycle',
            'from' => 'Northtown',
            'to' => null,
            'south' => 10.5,
            'west' => 20.5,
            'north' => 11.5,
            'east' => 21.25,
        ]], 'userErrors' => []]]], self::ask(
            '{ mapRoutes(query: "river", near: [{ latitude: 11.5, longitude: 21 }]) '
            . '{ routes { mapId name ref type from to south west north east } userErrors { code } } }',
            [SearchRoutes::class => $search],
        ));
        self::assertEquals(new RouteQuery('river', [[11.5, 21.0]]), $search->received());
    }

    #[DataProvider('noPlaces')]
    public function testNoRoutesLookedUp(DomainError $error, string $field, string $code): void
    {
        self::assertSame(
            ['data' => ['mapRoutes' => [
                'routes' => [],
                'userErrors' => [['path' => [$field], 'code' => $code]],
            ]]],
            self::ask(
                '{ mapRoutes(query: "river", near: []) { routes { name } userErrors { path code } } }',
                [SearchRoutes::class => StandIn::giving($error)],
            ),
        );
    }

    public function testSpotsMerged(): void
    {
        $query = 'mutation { mergeSpots(keep: "one", merge: "two") { spot { id } userErrors { path code } } }';
        $merge = StandIn::giving(self::spot());

        self::assertSame(
            ['data' => ['mergeSpots' => ['spot' => ['id' => self::ID], 'userErrors' => []]]],
            self::ask($query, [MergeSpots::class => $merge]),
        );
        self::assertEquals(new SpotsToMerge('one', 'two'), $merge->received());
        self::assertSame(
            ['data' => ['mergeSpots' => [
                'spot' => null,
                'userErrors' => [['path' => ['merge'], 'code' => 'NOT_FOUND']],
            ]]],
            self::ask($query, [MergeSpots::class => StandIn::giving(new NoSuchSpot('merge'))]),
        );
    }

    public function testASpotRemoved(): void
    {
        $query = 'mutation { removeSpot(id: "' . self::ID . '") { removedId userErrors { path code } } }';
        $remove = StandIn::giving(new RemovedSpot(Uuid::fromTrusted(self::ID)));

        self::assertSame(
            ['data' => ['removeSpot' => ['removedId' => self::ID, 'userErrors' => []]]],
            self::ask($query, [RemoveSpot::class => $remove]),
        );
        self::assertEquals(new SpotToRemove(self::ID), $remove->received());
        self::assertSame(
            ['data' => ['removeSpot' => [
                'removedId' => null,
                'userErrors' => [['path' => ['id'], 'code' => 'NOT_FOUND']],
            ]]],
            self::ask($query, [RemoveSpot::class => StandIn::giving(new NoSuchSpot('id'))]),
        );
    }

    /** @return iterable<string, array{string, class-string}> */
    public static function broken(): iterable
    {
        yield 'spots' => ['{ spots { id } }', ShowSpots::class];
        yield 'mapPlaces' => ['{ mapPlaces(query: "a") { places { name } } }', SearchMap::class];
        yield 'saveSpot' => [
            'mutation { saveSpot(input: { name: "a", latitude: 1, longitude: 1 }) { outcome } }',
            SaveSpot::class,
        ];
        yield 'changeSpot' => ['mutation { changeSpot(input: { id: "a" }) { spot { id } } }', ChangeSpot::class];
        yield 'spotsNear' => ['{ spotsNear(id: "a") { meters } }', ShowNear::class];
        yield 'mapRoutes' => ['{ mapRoutes(query: "ab", near: []) { routes { name } } }', SearchRoutes::class];
        yield 'setSpotRoute' => [
            'mutation { setSpotRoute(input: { id: "a", lines: [] }) { spot { id } } }',
            SetSpotRoute::class,
        ];
        yield 'removeSpotRoute' => ['mutation { removeSpotRoute(id: "a") { spot { id } } }', RemoveSpotRoute::class];
        yield 'removeSpot' => ['mutation { removeSpot(id: "a") { removedId } }', RemoveSpot::class];
    }

    /** @param class-string $useCase */
    #[DataProvider('broken')]
    public function testAStoreThatIsDownIsAGraphQLError(string $query, string $useCase): void
    {
        $down = StandIn::giving(new BrokenPipe(new RuntimeException('Down'), 'step'));

        self::assertArrayHasKey('errors', self::ask($query, [$useCase => $down]));
    }

    public function testAFilterThatIsNoneIsAGraphQLError(): void
    {
        $refused = StandIn::giving(new InvalidValue('countryCode', 'INVALID', 'No.'));

        self::assertArrayHasKey('errors', self::ask('{ spots { id } }', [ShowSpots::class => $refused]));
        self::assertArrayHasKey(
            'errors',
            self::ask('{ spotsNear(id: "a") { meters } }', [ShowNear::class => $refused]),
        );
    }

    private static function spot(?Route $route = null): ShownSpot
    {
        $at = new DateTimeImmutable('2026-05-10T12:00:00Z');

        return new ShownSpot(new Spot(
            Uuid::fromTrusted(self::ID),
            SpotName::fromTrusted('Silver Falls'),
            SpotKind::Waterfall,
            Position::fromTrusted(11.5, 21.25),
            MapId::fromTrusted('way/1'),
            CountryCode::fromTrusted('XW'),
            SpotNote::fromTrusted('Go in spring'),
            true,
            true,
            [new SpotReference(
                Uuid::fromTrusted(self::REFERENCE),
                WebAddress::fromTrusted('https://www.tiktok.com/@somebody/video/1'),
                'Ten places',
                $at,
            )],
            $at,
            $route,
        ), 'Westland');
    }

    /**
     * @param array<class-string, StandIn> $useCases
     * @param array<string, mixed> $variables
     * @return array<array-key, mixed>
     */
    private static function ask(string $query, array $useCases, array $variables = []): array
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($useCases),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint(Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]));
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }
        $json = Responses::json($answer);
        self::assertIsArray($json);

        return $json;
    }
}
