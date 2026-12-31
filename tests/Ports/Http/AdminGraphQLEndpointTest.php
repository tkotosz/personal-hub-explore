<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\CountryNumbers;
use App\Application\DrawBorders\Data\BordersToDraw;
use App\Application\DrawBorders\Data\DrawnBorders;
use App\Application\DrawBorders\DrawBorders;
use App\Application\FilterInput;
use App\Application\IgnoreSummitPhotos\Data\PhotosOnSummit;
use App\Application\IgnoreSummitPhotos\IgnoreSummitPhotos;
use App\Application\MarkPlace\Data\PlaceToMark;
use App\Application\MarkPlace\MarkPlace;
use App\Application\RegionNumbers;
use App\Application\ShowCountries\Data\CountriesQuery;
use App\Application\ShowCountries\Data\ShownCountries;
use App\Application\ShowCountries\ShowCountries;
use App\Application\ShowDays\Data\DaysQuery;
use App\Application\ShowDays\Data\ShownDays;
use App\Application\ShowDays\ShowDays;
use App\Application\ShowExploredSummits\Data\ExploredSummitsQuery;
use App\Application\ShowExploredSummits\Data\ShownExploredSummits;
use App\Application\ShowExploredSummits\ShowExploredSummits;
use App\Application\ShowOnSite\Data\PlacesOnSite;
use App\Application\ShowOnSite\ShowOnSite;
use App\Application\ShowPeaks\Data\PeaksQuery;
use App\Application\ShowPeaks\Data\ShownPeaks;
use App\Application\ShowPeaks\ShowPeaks;
use App\Application\ShowPlacesReached\Data\ActivityPlaces;
use App\Application\ShowPlacesReached\Data\PlacesReachedQuery;
use App\Application\ShowPlacesReached\Data\ShownPlacesReached;
use App\Application\ShowPlacesReached\ShowPlacesReached;
use App\Application\ShowRegions\Data\RegionsQuery;
use App\Application\ShowRegions\Data\ShownRegions;
use App\Application\ShowRegions\ShowRegions;
use App\Application\ShowSitePlaces\Data\ShownSitePlaces;
use App\Application\ShowSitePlaces\Data\SitePlacesQuery;
use App\Application\ShowSitePlaces\ShowSitePlaces;
use App\Application\ShowStatus\Data\Status;
use App\Application\ShowStatus\ShowStatus;
use App\Application\ShowSummits\Data\ShownSummits;
use App\Application\ShowSummits\ShowSummits;
use App\Application\ShowSummitsStatus\Data\SummitsStatus;
use App\Application\ShowSummitsStatus\ShowSummitsStatus;
use App\Application\ShowTowns\Data\ShownTowns;
use App\Application\ShowTowns\Data\TownsQuery;
use App\Application\ShowTowns\ShowTowns;
use App\Application\TownNumbers;
use App\Application\UnmarkPlace\Data\PlaceToUnmark;
use App\Application\UnmarkPlace\Data\Unmarked;
use App\Application\UnmarkPlace\UnmarkPlace;
use App\Domain\Country;
use App\Domain\CountryCode;
use App\Domain\Day;
use App\Domain\DayThere;
use App\Domain\ExploredSummit;
use App\Domain\InvalidValue;
use App\Domain\Mark;
use App\Domain\NoSuchPlace;
use App\Domain\Peak;
use App\Domain\Place;
use App\Domain\PlaceId;
use App\Domain\Presence;
use App\Domain\SiteState;
use App\Domain\Source;
use App\Domain\SourceReading;
use App\Domain\Summit;
use App\Domain\SummitDay;
use App\Domain\SummitReached;
use App\Domain\Town;
use App\Domain\TownReached;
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
        $show = StandIn::giving(new ShownCountries([
            new CountryNumbers(self::westland(), self::presence(), 2, 1, 40, 3),
        ]));
        $draw = StandIn::giving(new DrawnBorders(['XW' => ['ring']]));

        $answer = self::ask('{ exploreCountries(all: true, filter: '
            . '{ source: ACTIVITIES, sports: ["cycling"], from: "2025-01-01", to: "2025-12-31" }) '
            . '{ code name visited dayCount activityCount photoCount firstDay lastDay mark { been year } '
            . 'regionCount visitedRegionCount townCount visitedTownCount shape } }', [
                ShowCountries::class => $show,
                DrawBorders::class => $draw,
            ]);

        self::assertEquals(new CountriesQuery(
            new FilterInput(Source::Activity, ['cycling'], '2025-01-01', '2025-12-31'),
            all: true,
        ), $show->received());
        self::assertEquals(BordersToDraw::ofCountry('XW'), $draw->received());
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
            'townCount' => 40,
            'visitedTownCount' => 3,
            'shape' => ['ring'],
        ]]]], $answer);
    }

    public function testThePlacesOnTheSite(): void
    {
        $fields = '{ isShown countryCount townCount summitCount renewedAt }';
        $made = new SiteState(new DateTimeImmutable('2026-05-10T12:00:00+02:00'), 'said', 3, 2, 1);
        $shown = ['isShown' => true, 'countryCount' => 3, 'townCount' => 2, 'summitCount' => 1];
        $shown = [...$shown, 'renewedAt' => '2026-05-10T10:00:00.000Z'];
        $show = StandIn::giving(new ShownSitePlaces($made));
        self::assertSame(
            ['data' => ['sitePlaces' => $shown]],
            self::ask("{ sitePlaces $fields }", [ShowSitePlaces::class => $show]),
        );
        self::assertEquals(new SitePlacesQuery(), $show->received());

        $switch = "mutation(\$isShown: Boolean!) { showSitePlaces(isShown: \$isShown) { sitePlaces $fields"
            . ' userErrors { code } } }';
        $on = StandIn::giving(new ShownSitePlaces($made));
        self::assertSame(
            ['data' => ['showSitePlaces' => ['sitePlaces' => $shown, 'userErrors' => []]]],
            self::ask($switch, [ShowOnSite::class => $on], ['isShown' => true]),
        );
        self::assertEquals(new PlacesOnSite(true), $on->received());

        $off = StandIn::giving(new ShownSitePlaces(null));
        $nothing = ['isShown' => false, 'countryCount' => 0, 'townCount' => 0, 'summitCount' => 0];
        self::assertSame(
            ['data' => ['showSitePlaces' => [
                'sitePlaces' => [...$nothing, 'renewedAt' => null],
                'userErrors' => [],
            ]]],
            self::ask($switch, [ShowOnSite::class => $off], ['isShown' => false]),
        );
        self::assertEquals(new PlacesOnSite(false), $off->received());

        $broken = self::ask("{ sitePlaces $fields }", [
            ShowSitePlaces::class => StandIn::giving(new BrokenPipe(new RuntimeException('Down'), 'step')),
        ]);
        self::assertArrayHasKey('errors', $broken);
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
        self::assertEquals(BordersToDraw::ofRegionsIn('XW'), $draw->received());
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

    public function testTheBordersOfSomeRegions(): void
    {
        $draw = StandIn::giving(new DrawnBorders(['relation/1' => ['ring']]));

        $answer = self::ask(
            '{ exploreRegionBorders(ids: ["relation/1", "relation/9"]) { id shape } }',
            [DrawBorders::class => $draw],
        );

        self::assertEquals(BordersToDraw::ofRegions(['relation/1', 'relation/9']), $draw->received());
        self::assertSame(
            ['data' => ['exploreRegionBorders' => [['id' => 'relation/1', 'shape' => ['ring']]]]],
            $answer,
        );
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
        self::assertEquals(DaysQuery::inRegion('relation/1', new FilterInput(), 1, 2), $days->received());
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

    public function testARegionWithItsTowns(): void
    {
        $regions = StandIn::giving(new ShownRegions([self::north()]));
        $towns = StandIn::giving(new ShownTowns([
            self::town(11, 'Northtown', self::presence()),
            self::town(15, 'Hilltown', new Presence(false, 1, 0, 2, null, null, null)),
        ]));
        $draw = StandIn::giving(new DrawnBorders(['relation/11' => ['ring']]));

        $answer = self::ask('{ exploreRegion(id: "relation/1") { townCount visitedTownCount '
            . 'towns { id name countryCode countryName regionId regionName visited passed photoCount shape } } }', [
                ShowRegions::class => $regions,
                ShowTowns::class => $towns,
                DrawBorders::class => $draw,
            ]);

        self::assertEquals(TownsQuery::ofRegion('relation/1', new FilterInput()), $towns->received());
        self::assertEquals(BordersToDraw::ofTowns(['relation/11', 'relation/15']), $draw->received());
        $where = [
            'countryCode' => 'XW',
            'countryName' => 'Westland',
            'regionId' => 'relation/1',
            'regionName' => 'North',
        ];
        self::assertSame(['data' => ['exploreRegion' => ['townCount' => 12, 'visitedTownCount' => 1, 'towns' => [
            ['id' => 'relation/11', 'name' => 'Northtown', ...$where, 'visited' => true, 'passed' => false,
                'photoCount' => 1, 'shape' => ['ring']],
            ['id' => 'relation/15', 'name' => 'Hilltown', ...$where, 'visited' => false, 'passed' => true,
                'photoCount' => 2, 'shape' => []],
        ]]]], $answer);
    }

    public function testATownWithItsDays(): void
    {
        $towns = StandIn::giving(new ShownTowns([self::town(11, 'Northtown', self::presence())]));
        $days = StandIn::giving(new ShownDays([new DayThere(Day::fromTrusted('2025-07-03'), ['a1'], [])], 3));

        $answer = self::ask('{ exploreTown(id: "relation/11") { name days(first: 1) { totalCount nodes { day } } } }', [
            ShowTowns::class => $towns,
            ShowDays::class => $days,
        ]);

        self::assertEquals(TownsQuery::town('relation/11', new FilterInput()), $towns->received());
        self::assertEquals(DaysQuery::inTown('relation/11', new FilterInput(), 1, 0), $days->received());
        self::assertSame(['data' => ['exploreTown' => ['name' => 'Northtown', 'days' => [
            'totalCount' => 3,
            'nodes' => [['day' => '2025-07-03']],
        ]]]], $answer);
    }

    public function testEveryTownTheOwnerWasIn(): void
    {
        $towns = StandIn::giving(new ShownTowns([self::town(11, 'Northtown', self::presence())]));

        $answer = self::ask('{ exploreTowns(filter: { source: PHOTOS }) { name } }', [ShowTowns::class => $towns]);

        self::assertEquals(TownsQuery::seen(new FilterInput(Source::Photo)), $towns->received());
        self::assertSame(['data' => ['exploreTowns' => [['name' => 'Northtown']]]], $answer);
    }

    public function testTheTownsActivitiesReached(): void
    {
        $show = StandIn::giving(self::placesReached());
        $reached = static fn (string $town, string $at, bool $isFirst): array => [
            'town' => ['id' => $town, 'country' => 'XW'],
            'enteredAt' => $at,
            'isFirst' => $isFirst,
        ];

        self::assertSame(['data' => ['placesReached' => ['isCurrent' => true, 'activities' => [
            ['id' => 'a1', 'towns' => [
                $reached('relation/11', '2025-07-01T09:00:00.000Z', true),
                $reached('relation/12', '2025-07-01T08:00:00.000Z', false),
            ], 'summits' => [[
                'summit' => ['name' => 'Kettle Hill', 'elevationMeters' => 437],
                'reachedAt' => '2025-07-01T09:30:00.000Z',
                'isFirst' => true,
            ]]],
            ['id' => 'a2', 'towns' => [], 'summits' => []],
        ]]]], self::ask('{ placesReached(ids: ["a1", "a2", "a3"]) { isCurrent activities { id towns '
            . '{ town { id country } enteredAt isFirst } summits { summit { name elevationMeters } reachedAt isFirst } '
            . '} } }', [ShowPlacesReached::class => $show]));
        self::assertEquals(new PlacesReachedQuery(['a1', 'a2', 'a3']), $show->received());

        $all = StandIn::giving(self::placesReached());
        self::ask('{ placesReached { isCurrent } }', [ShowPlacesReached::class => $all]);
        self::assertEquals(new PlacesReachedQuery(), $all->received());
    }

    public function testTheTownsOfAnActivityOfAnotherService(): void
    {
        $show = StandIn::giving(self::placesReached());

        self::assertSame(
            ['data' => ['_entities' => [['towns' => [
                ['town' => ['name' => 'Southtown']],
                ['town' => ['name' => 'Northtown']],
            ]]]]],
            self::ask(
                'query($them: [_Any!]!) { _entities(representations: $them) '
                . '{ ... on Activity { towns { town { name } } } } }',
                [ShowPlacesReached::class => $show],
                ['them' => [['__typename' => 'Activity', 'id' => 'a1']]],
            ),
            'in the order it came near their centers',
        );
        self::assertEquals(new PlacesReachedQuery(['a1']), $show->received());
    }

    public function testTheSummitsOfAnActivityOfAnotherService(): void
    {
        $show = StandIn::giving(self::placesReached());

        self::assertSame(['data' => ['_entities' => [['summits' => [[
            'summit' => ['id' => 'node/1', 'kind' => 'PEAK', 'visitCount' => 2, 'visits' => [
                ['activity' => ['id' => 'a2']],
                ['activity' => ['id' => 'a1']],
            ]],
            'distanceMeters' => 12.5,
        ]]]]]], self::ask(
            'query($them: [_Any!]!) { _entities(representations: $them) { ... on Activity { summits '
            . '{ summit { id kind visitCount visits { activity { id } } } distanceMeters } } } }',
            [ShowPlacesReached::class => $show, ShowSummits::class => StandIn::giving(self::summits())],
            ['them' => [['__typename' => 'Activity', 'id' => 'a1']]],
        ));
        self::assertEquals(new PlacesReachedQuery(['a1']), $show->received());
    }

    public function testEverySummit(): void
    {
        self::assertSame(['data' => ['summits' => [[
            'id' => 'node/1',
            'kind' => 'PEAK',
            'name' => 'Kettle Hill',
            'elevationMeters' => 437,
            'latitude' => 11.5,
            'longitude' => 21,
            'visitCount' => 2,
            'firstVisitAt' => '2025-07-01T09:30:00.000Z',
            'lastVisitAt' => '2025-07-02T09:30:00.000Z',
            'visits' => [
                ['activity' => ['id' => 'a2'], 'reachedAt' => '2025-07-02T09:30:00.000Z', 'isFirst' => false],
                ['activity' => ['id' => 'a1'], 'reachedAt' => '2025-07-01T09:30:00.000Z', 'isFirst' => true],
            ],
        ]]]], self::ask(
            '{ summits { id kind name elevationMeters latitude longitude visitCount firstVisitAt lastVisitAt '
            . 'visits { activity { id } reachedAt isFirst } } }',
            [ShowSummits::class => StandIn::giving(self::summits())],
        ));
    }

    public function testEverySummitTheOwnerWasOn(): void
    {
        $show = StandIn::giving(new ShownExploredSummits(self::exploredSummits()));

        self::assertSame(['data' => ['exploreSummits' => [
            ['id' => 'node/1', 'kind' => 'PEAK', 'name' => 'Kettle Hill', 'elevationMeters' => 437, 'latitude' => 11.5,
                'longitude' => 21, 'reached' => true, 'ignoresPhotos' => false, 'dayCount' => 2, 'activityCount' => 1,
                'photoCount' => 3, 'firstDay' => '2015-08-20', 'lastDay' => '2025-07-03'],
            ['id' => 'node/3', 'kind' => 'PEAK', 'name' => 'Far Rock', 'elevationMeters' => null, 'latitude' => 11.9,
                'longitude' => 20.5, 'reached' => false, 'ignoresPhotos' => true, 'dayCount' => 0, 'activityCount' => 0,
                'photoCount' => 0, 'firstDay' => null, 'lastDay' => null],
        ]]], self::ask(
            '{ exploreSummits { id kind name elevationMeters latitude longitude reached ignoresPhotos dayCount '
            . 'activityCount photoCount firstDay lastDay } }',
            [ShowExploredSummits::class => $show],
        ));
        self::assertEquals(new ExploredSummitsQuery(), $show->received());
    }

    public function testASummitWithItsDays(): void
    {
        $show = StandIn::giving(new ShownExploredSummits(self::exploredSummits()));
        $ask = '{ exploreSummit(id: "node/1") { name days(first: 1, offset: 1) { totalCount '
            . 'nodes { day activities { id } photoCount photoIds(first: 1) } } } }';

        self::assertSame(['data' => ['exploreSummit' => ['name' => 'Kettle Hill', 'days' => [
            'totalCount' => 2,
            'nodes' => [['day' => '2015-08-20', 'activities' => [], 'photoCount' => 2, 'photoIds' => ['p1']]],
        ]]]], self::ask($ask, [ShowExploredSummits::class => $show]));
        self::assertEquals(new ExploredSummitsQuery('node/1'), $show->received());
        self::assertSame(
            ['data' => ['exploreSummit' => null]],
            self::ask($ask, [ShowExploredSummits::class => StandIn::giving(new ShownExploredSummits([]))]),
        );
    }

    public function testNotOnASummit(): void
    {
        $ignore = StandIn::giving(self::exploredSummits()[1]);
        $ask = 'mutation($ignore: Boolean! = true) { ignoreSummitPhotos(id: "node/3", ignore: $ignore) '
            . '{ summit { name ignoresPhotos } userErrors { path code } } }';

        self::assertSame(['data' => ['ignoreSummitPhotos' => [
            'summit' => ['name' => 'Far Rock', 'ignoresPhotos' => true],
            'userErrors' => [],
        ]]], self::ask($ask, [IgnoreSummitPhotos::class => $ignore]));
        self::assertEquals(new PhotosOnSummit('node/3', ignore: true), $ignore->received());

        $count = StandIn::giving(new NoSuchPlace());
        self::assertSame(['data' => ['ignoreSummitPhotos' => [
            'summit' => null,
            'userErrors' => [['path' => ['id'], 'code' => 'NOT_FOUND']],
        ]]], self::ask($ask, [IgnoreSummitPhotos::class => $count], ['ignore' => false]));
        self::assertEquals(new PhotosOnSummit('node/3', ignore: false), $count->received());
    }

    public function testThePeaksOfACountry(): void
    {
        $peaks = StandIn::giving(new ShownPeaks([
            [InventedWorld::peak(1, 'Kettle Hill', 'Northtown', 437), true],
            [InventedWorld::peak(3, 'Far Rock', 'the far north'), false],
        ]));

        self::assertSame(['data' => ['peaks' => [
            ['id' => 'node/1', 'elevationMeters' => 437, 'latitude' => 11.5, 'isReached' => true],
            ['id' => 'node/3', 'elevationMeters' => null, 'latitude' => 11.9, 'isReached' => false],
        ]]], self::ask(
            '{ peaks(country: "XW") { id elevationMeters latitude isReached } }',
            [ShowPeaks::class => $peaks],
        ));
        self::assertEquals(new PeaksQuery('XW'), $peaks->received());
    }

    public function testWhatIsKnownOfThePeaks(): void
    {
        $status = new SummitsStatus(
            [[CountryCode::fromTrusted('XW'), 3, new DateTimeImmutable('2026-05-10T12:00:00Z')]],
            ['a4'],
        );

        self::assertSame(['data' => ['summitsStatus' => [
            'countries' => [['country' => 'XW', 'peaks' => 3, 'refreshedAt' => '2026-05-10T12:00:00.000Z']],
            'activitiesWithoutPeaksAround' => [['id' => 'a4']],
        ]]], self::ask(
            '{ summitsStatus { countries { country peaks refreshedAt } activitiesWithoutPeaksAround { id } } }',
            [ShowSummitsStatus::class => StandIn::giving($status)],
        ));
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
            [self::westland()],
            [self::eastland()],
            'No answer',
            Day::fromTrusted('2025-07-01'),
            ['cycling' => 2],
        ));

        self::assertSame(['data' => ['exploreStatus' => [
            'activitiesReadAt' => '2026-05-10T12:00:00.000Z',
            'photosReadAt' => null,
            'waitingFor' => ['Westland'],
            'waitingForTowns' => ['Westland'],
            'waitingForSummits' => ['Eastland'],
            'problem' => 'No answer',
            'firstDay' => '2025-07-01',
            'sports' => [['sport' => 'cycling', 'activityCount' => 2]],
        ]]], self::ask(
            '{ exploreStatus { activitiesReadAt photosReadAt waitingFor waitingForTowns waitingForSummits '
            . 'problem firstDay sports { sport activityCount } } }',
            [ShowStatus::class => $status],
        ));
    }

    public function testAPlaceMarkedAndUnmarked(): void
    {
        $west = CountryCode::fromTrusted('XW');
        $mark = StandIn::giving(Mark::been(new Place($west), null));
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

    private static function eastland(): Country
    {
        return new Country(CountryCode::fromTrusted('XE'), 'Eastland', InventedWorld::box(10.0, 12.0, 22.0, 24.0));
    }

    private static function north(): RegionNumbers
    {
        $border = InventedWorld::region(1, 'North', InventedWorld::box(11.0, 12.0, 20.0, 22.0));

        return new RegionNumbers($border->region, self::westland(), self::presence(), 12, 1);
    }

    private static function town(int $number, string $name, Presence $presence): TownNumbers
    {
        $town = new Town(PlaceId::fromTrusted("relation/$number"), self::north()->region, $name);

        return new TownNumbers($town, self::westland(), $presence);
    }

    /** In the first town, then in the second, which it reached before it came near the center of the first. */
    private static function placesReached(): ShownPlacesReached
    {
        $town = static fn (int $number, string $name, string $at, bool $isFirst): array => [
            new TownReached(PlaceId::fromTrusted("relation/$number"), new DateTimeImmutable($at), $isFirst),
            self::town($number, $name, self::presence())->town,
        ];

        return new ShownPlacesReached(true, [
            'a1' => new ActivityPlaces([
                $town(11, 'Northtown', '2025-07-01T09:00:00Z', true),
                $town(12, 'Southtown', '2025-07-01T08:00:00Z', false),
            ], [self::reached('a1', '2025-07-01T09:30:00Z', true)]),
            'a2' => new ActivityPlaces([], []),
        ]);
    }

    private static function reached(string $activity, string $at, bool $isFirst): SummitReached
    {
        $hill = InventedWorld::peak(1, 'Kettle Hill', 'Northtown', 437);

        return new SummitReached($activity, $hill, new DateTimeImmutable($at), 12.5, $isFirst);
    }

    private static function summits(): ShownSummits
    {
        return new ShownSummits(Summit::all([
            self::reached('a1', '2025-07-01T09:30:00Z', true),
            self::reached('a2', '2025-07-02T09:30:00Z', false),
        ]));
    }

    /** @return list<ExploredSummit> one reached, and one whose photos do not count */
    private static function exploredSummits(): array
    {
        [$hill, $rock] = [
            InventedWorld::peak(1, 'Kettle Hill', 'Northtown', 437),
            InventedWorld::peak(3, 'Far Rock', 'the far north'),
        ];

        return ExploredSummit::all([
            self::summitDay($hill, '2015-08-20', [], ['p1', 'p2']),
            self::summitDay($hill, '2025-07-03', ['a1'], ['p3']),
            self::summitDay($rock, '2016-01-01', [], ['p4']),
        ], [$rock]);
    }

    /**
     * @param list<string> $activities
     * @param list<string> $photos
     */
    private static function summitDay(Peak $peak, string $day, array $activities, array $photos): SummitDay
    {
        $there = new DayThere(Day::fromTrusted($day), $activities, $photos);

        return new SummitDay($peak, $there, new DateTimeImmutable("{$day}T09:30:00Z"));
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
            Mark::been(new Place(CountryCode::fromTrusted('XW')), Year::fromTrusted(2012)),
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
