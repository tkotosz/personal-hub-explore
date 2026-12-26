<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\CountryNumbers;
use App\Application\DrawBorders\Data\BordersToDraw;
use App\Application\DrawBorders\Data\DrawnBorders;
use App\Application\DrawBorders\DrawBorders;
use App\Application\FilterInput;
use App\Application\MarkPlace\Data\PlaceToMark;
use App\Application\MarkPlace\MarkPlace;
use App\Application\RegionNumbers;
use App\Application\ShowCountries\Data\CountriesQuery;
use App\Application\ShowCountries\Data\ShownCountries;
use App\Application\ShowCountries\ShowCountries;
use App\Application\ShowDays\Data\DaysQuery;
use App\Application\ShowDays\Data\ShownDays;
use App\Application\ShowDays\ShowDays;
use App\Application\ShowRegions\Data\RegionsQuery;
use App\Application\ShowRegions\Data\ShownRegions;
use App\Application\ShowRegions\ShowRegions;
use App\Application\ShowStatus\Data\Status;
use App\Application\ShowStatus\ShowStatus;
use App\Application\UnmarkPlace\Data\PlaceToUnmark;
use App\Application\UnmarkPlace\Data\Unmarked;
use App\Application\UnmarkPlace\UnmarkPlace;
use App\Domain\Country;
use App\Domain\CountryCode;
use App\Domain\Day;
use App\Domain\DayThere;
use App\Domain\InvalidValue;
use App\Domain\Mark;
use App\Domain\NoSuchPlace;
use App\Domain\Presence;
use App\Domain\Source;
use App\Domain\SourceReading;
use App\Domain\Year;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\Support\InventedWorld;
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

/** The GraphQL endpoint on requests, stand-ins in place of its use cases: the translation both ways. */
final class AdminGraphQLEndpointTest extends TestCase
{
    private const string MARK = 'mutation($input: MarkExploredInput!) { markExplored(input: $input) '
        . '{ country { code } userErrors { path code } } }';

    public function testTheCountries(): void
    {
        $show = StandIn::giving(new ShownCountries([new CountryNumbers(self::westland(), self::presence(), 2, 1)]));
        $draw = StandIn::giving(new DrawnBorders(['XW' => ['ring']]));

        $answer = self::ask('{ exploreCountries(all: true, filter: '
            . '{ source: ACTIVITIES, sports: ["cycling"], from: "2025-01-01", to: "2025-12-31" }) '
            . '{ code name visited dayCount activityCount photoCount firstDay lastDay mark { been year } '
            . 'regionCount visitedRegionCount shape } }', [ShowCountries::class => $show, DrawBorders::class => $draw]);

        self::assertEquals(new CountriesQuery(
            new FilterInput(Source::Activity, ['cycling'], '2025-01-01', '2025-12-31'),
            all: true,
        ), $show->received());
        self::assertEquals(new BordersToDraw('XW', regions: false), $draw->received());
        self::assertSame(['data' => ['exploreCountries' => [[
            'code' => 'XW',
            'name' => 'Westland',
            'visited' => true,
            'dayCount' => 3,
            'activityCount' => 2,
            'photoCount' => 1,
            'firstDay' => '2025-07-01',
            'lastDay' => '2025-07-03',
            'mark' => ['been' => true, 'year' => 2012],
            'regionCount' => 2,
            'visitedRegionCount' => 1,
            'shape' => ['ring'],
        ]]]], $answer);
    }

    public function testACountryWithItsRegions(): void
    {
        $countries = StandIn::giving(new ShownCountries([
            new CountryNumbers(self::westland(), self::nothing(), null, 0),
        ]));
        $regions = StandIn::giving(new ShownRegions([self::north()]));
        $draw = StandIn::giving(new DrawnBorders(['relation/1' => ['ring']]));

        $answer = self::ask('{ exploreCountry(code: "XW", filter: { source: PHOTOS }) { visited firstDay mark { been } '
            . 'regionCount regions { id name countryCode countryName visited dayCount shape } } }', [
                ShowCountries::class => $countries,
                ShowRegions::class => $regions,
                DrawBorders::class => $draw,
            ]);

        $filter = new FilterInput(Source::Photo);
        self::assertEquals(new CountriesQuery($filter, code: 'XW'), $countries->received());
        self::assertEquals(RegionsQuery::ofCountry('XW', $filter), $regions->received());
        self::assertEquals(new BordersToDraw('XW', regions: true), $draw->received());
        self::assertSame(['data' => ['exploreCountry' => [
            'visited' => false,
            'firstDay' => null,
            'mark' => null,
            'regionCount' => null,
            'regions' => [[
                'id' => 'relation/1',
                'name' => 'North',
                'countryCode' => 'XW',
                'countryName' => 'Westland',
                'visited' => true,
                'dayCount' => 3,
                'shape' => ['ring'],
            ]],
        ]]], $answer);
    }

    public function testARegionWithItsDays(): void
    {
        $regions = StandIn::giving(new ShownRegions([self::north()]));
        $days = StandIn::giving(new ShownDays([
            new DayThere(Day::fromTrusted('2025-07-03'), ['a1'], ['p1', 'p2', 'p3']),
        ], 3));

        $answer = self::ask('{ exploreRegion(id: "relation/1") { name days(first: 1, offset: 2) { totalCount '
            . 'nodes { day activities { id } photoCount photoIds(first: 2) } } } }', [
                ShowRegions::class => $regions,
                ShowDays::class => $days,
            ]);

        self::assertEquals(RegionsQuery::region('relation/1', new FilterInput()), $regions->received());
        self::assertEquals(new DaysQuery('relation/1', new FilterInput(), 1, 2), $days->received());
        self::assertSame(['data' => ['exploreRegion' => ['name' => 'North', 'days' => [
            'totalCount' => 3,
            'nodes' => [[
                'day' => '2025-07-03',
                'activities' => [['id' => 'a1']],
                'photoCount' => 3,
                'photoIds' => ['p1', 'p2'],
            ]],
        ]]]], $answer);
    }

    public function testNoSuchCountryAndRegion(): void
    {
        self::assertSame(['data' => ['exploreCountry' => null, 'exploreRegion' => null]], self::ask(
            '{ exploreCountry(code: "XX") { name } exploreRegion(id: "XX") { name } }',
            [
                ShowCountries::class => StandIn::giving(new ShownCountries([])),
                ShowRegions::class => StandIn::giving(new ShownRegions([])),
            ],
        ));
    }

    public function testTheStatus(): void
    {
        $readAt = new DateTimeImmutable('2026-05-10T12:00:00Z');
        $status = StandIn::giving(new Status(
            new SourceReading(Source::Activity)->done($readAt, '', ''),
            new SourceReading(Source::Photo),
            [self::westland()],
            'No answer',
            Day::fromTrusted('2025-07-01'),
            ['cycling' => 2],
        ));

        self::assertSame(['data' => ['exploreStatus' => [
            'activitiesReadAt' => '2026-05-10T12:00:00.000Z',
            'photosReadAt' => null,
            'waitingFor' => ['Westland'],
            'problem' => 'No answer',
            'firstDay' => '2025-07-01',
            'sports' => [['sport' => 'cycling', 'activityCount' => 2]],
        ]]], self::ask(
            '{ exploreStatus { activitiesReadAt photosReadAt waitingFor problem firstDay '
            . 'sports { sport activityCount } } }',
            [ShowStatus::class => $status],
        ));
    }

    public function testAPlaceMarkedAndUnmarked(): void
    {
        $west = CountryCode::fromTrusted('XW');
        $mark = StandIn::giving(Mark::been($west, null, null));
        $unmark = StandIn::giving(new Unmarked($west));
        $show = StandIn::giving(new ShownCountries([new CountryNumbers(self::westland(), self::presence(), 2, 1)]));

        self::assertSame(
            ['data' => ['markExplored' => ['country' => ['code' => 'XW'], 'userErrors' => []]]],
            self::ask(self::MARK, [MarkPlace::class => $mark, ShowCountries::class => $show], [
                'input' => ['place' => 'XW', 'year' => 2012],
            ]),
        );
        self::assertEquals(new PlaceToMark('XW', true, 2012), $mark->received());
        self::assertEquals(new CountriesQuery(new FilterInput(), code: 'XW'), $show->received());

        self::assertSame(
            ['data' => ['unmarkExplored' => ['country' => ['code' => 'XW'], 'userErrors' => []]]],
            self::ask(
                'mutation { unmarkExplored(place: "relation/1") { country { code } userErrors { code } } }',
                [UnmarkPlace::class => $unmark, ShowCountries::class => $show],
            ),
        );
        self::assertEquals(new PlaceToUnmark('relation/1'), $unmark->received());
    }

    /** @return iterable<string, array{DomainError, list<string>, string}> */
    public static function refusals(): iterable
    {
        yield 'no such place' => [new NoSuchPlace(), ['input', 'place'], 'NOT_FOUND'];
        yield 'a year' => [new InvalidValue('year', 'INVALID', 'No.'), ['input', 'year'], 'INVALID'];
    }

    /** @param list<string> $path */
    #[DataProvider('refusals')]
    public function testAMarkRefused(DomainError $error, array $path, string $code): void
    {
        self::assertSame(
            ['data' => ['markExplored' => [
                'country' => null,
                'userErrors' => [['path' => $path, 'code' => $code]],
            ]]],
            self::ask(self::MARK, [MarkPlace::class => StandIn::giving($error)], [
                'input' => ['place' => 'XX', 'been' => false],
            ]),
        );
    }

    /** @return iterable<string, array{DomainError}> */
    public static function failures(): iterable
    {
        yield 'a store that is down' => [new BrokenPipe(new RuntimeException('Down'), 'step')];
        yield 'a filter that is none' => [new InvalidValue('from', 'INVALID', 'No.')];
    }

    #[DataProvider('failures')]
    public function testWhatCannotBeShownIsAGraphQLError(DomainError $error): void
    {
        $answer = self::ask('{ exploreCountries { name } }', [ShowCountries::class => StandIn::giving($error)]);

        self::assertArrayHasKey('errors', $answer);
    }

    private static function westland(): Country
    {
        return new Country(CountryCode::fromTrusted('XW'), 'Westland', InventedWorld::box(10.0, 12.0, 20.0, 22.0));
    }

    private static function north(): RegionNumbers
    {
        $border = InventedWorld::region(1, 'North', InventedWorld::box(11.0, 12.0, 20.0, 22.0));

        return new RegionNumbers($border->region, self::westland(), self::presence());
    }

    private static function presence(): Presence
    {
        return new Presence(
            true,
            3,
            2,
            1,
            Day::fromTrusted('2025-07-01'),
            Day::fromTrusted('2025-07-03'),
            Mark::been(CountryCode::fromTrusted('XW'), null, Year::fromTrusted(2012)),
        );
    }

    private static function nothing(): Presence
    {
        return new Presence(false, 0, 0, 0, null, null, null);
    }

    /**
     * @param array<class-string, StandIn> $useCases
     * @param array<string, mixed> $variables
     * @return array<array-key, mixed>
     */
    private static function ask(string $query, array $useCases, array $variables = []): array
    {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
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
