<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\ShowPublicPlaces\Data\PublicPlacesQuery;
use App\Application\ShowPublicPlaces\Data\ShownPublicPlaces;
use App\Application\ShowPublicPlaces\ShowPublicPlaces;
use App\Domain\SiteArea;
use App\Domain\SitePlaces;
use App\Domain\SiteSummit;
use App\Presentation\Http\GraphQL\PublicGraphQLEndpoint;
use App\Presentation\Http\GraphQL\PublicSubgraph;
use App\Tests\TestContainer;
use GraphQL\Type\Definition\ObjectType;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The GraphQL endpoint of the public API on requests, a stand-in in place of its use case. */
final class PublicGraphQLEndpointTest extends TestCase
{
    private const string ALL = '{ publicPlaces { countryCount townCount summitCount countries { name strength shape }'
        . ' regions { name strength shape } towns { name strength shape }'
        . ' summits { name isPass elevationMeters latitude longitude } } }';

    public function testThePlaces(): void
    {
        $show = StandIn::giving(new ShownPublicPlaces(new SitePlaces(
            [new SiteArea('Eastland', 1, ['east']), new SiteArea('Westland', 5, ['west', 'islet'])],
            [new SiteArea('North', 4, ['north'])],
            [new SiteArea('Northtown', 3, ['town'])],
            [new SiteSummit('Low Gap', true, null, 10.5, 21.0)],
        )));

        $answer = self::ask(self::ALL, $show);

        self::assertEquals(new PublicPlacesQuery(), $show->received());
        self::assertSame(['data' => ['publicPlaces' => [
            'countryCount' => 2,
            'townCount' => 1,
            'summitCount' => 1,
            'countries' => [
                ['name' => 'Eastland', 'strength' => 1, 'shape' => ['east']],
                ['name' => 'Westland', 'strength' => 5, 'shape' => ['west', 'islet']],
            ],
            'regions' => [['name' => 'North', 'strength' => 4, 'shape' => ['north']]],
            'towns' => [['name' => 'Northtown', 'strength' => 3, 'shape' => ['town']]],
            'summits' => [[
                'name' => 'Low Gap',
                'isPass' => true,
                'elevationMeters' => null,
                'latitude' => 10.5,
                'longitude' => 21,
            ]],
        ]]], $answer);
    }

    public function testNoneWhileTheyAreNotShown(): void
    {
        self::assertSame(
            ['data' => ['publicPlaces' => null]],
            self::ask(self::ALL, StandIn::giving(new ShownPublicPlaces(null))),
        );
    }

    public function testAStoreThatIsDownSaysNothingOfItself(): void
    {
        $answer = self::ask(self::ALL, StandIn::giving(new BrokenPipe(new RuntimeException('secret'), 'step')));

        self::assertSame(['publicPlaces' => null], $answer['data'] ?? null);
        self::assertStringNotContainsString('secret', print_r($answer, true));
    }

    /** Everyone can read these. A field added here is one to think about first: it can hardly be taken back. */
    public function testTheFieldsAreTheseOnly(): void
    {
        $fields = [];
        foreach (TestContainer::create()->get(PublicSubgraph::class)->subgraph()->schema()->getTypeMap() as $type) {
            if ($type instanceof ObjectType && !str_starts_with($type->name, '_')) {
                $fields[$type->name] = $type->getFieldNames();
            }
        }
        ksort($fields);

        self::assertSame([
            'PublicArea' => ['name', 'strength', 'shape'],
            'PublicPeak' => ['name', 'isPass', 'elevationMeters', 'latitude', 'longitude'],
            'PublicPlaces' => [
                'countryCount',
                'townCount',
                'summitCount',
                'countries',
                'regions',
                'towns',
                'summits',
            ],
            'Query' => ['publicPlaces', '_service'],
        ], $fields);
    }

    /** @return array<array-key, mixed> */
    private static function ask(string $query, StandIn $useCase): array
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines
                => new Pipelines($c)->with([ShowPublicPlaces::class => $useCase]),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(PublicGraphQLEndpoint::class);
        $answer = $endpoint(Requests::json('/graphql/public', ['query' => $query]));
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }
        $json = Responses::json($answer);
        self::assertIsArray($json);

        return $json;
    }
}
