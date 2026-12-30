<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\OpenStreetMap;

use App\Domain\Area;
use App\Domain\MapId;
use App\Domain\RouteOnMap;
use App\Domain\SourceUnavailable;
use App\Infrastructure\OpenStreetMap\OverpassRoutes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** Overpass's answers as its documentation describes them, made up. */
final class OverpassRoutesTest extends TestCase
{
    private const array TRAIL = [
        'type' => 'relation',
        'id' => 1,
        'bounds' => ['minlat' => 10.5, 'minlon' => 21, 'maxlat' => 11.5, 'maxlon' => 21.25],
        'tags' => ['type' => 'route', 'route' => 'bicycle', 'name' => 'River Trail 10', 'ref' => 'R1', 'from' => 'A'],
    ];

    private string $asked = '';

    public function testAsksForRoutesByTheirName(): void
    {
        $routes = $this->map(['elements' => [
            self::TRAIL,
            [...self::TRAIL, 'id' => 2, 'tags' => ['route' => 'hiking', 'name' => 'River Trail 9', 'to' => 'B']],
            [...self::TRAIL, 'id' => 3, 'tags' => ['ref' => 'R3']],
            [...self::TRAIL, 'id' => 4, 'tags' => []],
            [...self::TRAIL, 'id' => 5, 'bounds' => ['minlat' => 1]],
            'nothing',
        ]])->find('River-Trail "](', new Area(10.4, 11.6, 20.9, 21.35));

        $area = new Area(10.5, 11.5, 21.0, 21.25);
        self::assertEquals([
            new RouteOnMap(MapId::fromTrusted('relation/3'), 'R3', 'R3', '', null, null, $area),
            new RouteOnMap(MapId::fromTrusted('relation/2'), 'River Trail 9', null, 'hiking', null, 'B', $area),
            new RouteOnMap(MapId::fromTrusted('relation/1'), 'River Trail 10', 'R1', 'bicycle', 'A', null, $area),
        ], $routes);
        self::assertSame('[out:json][timeout:25];relation["type"~"^(route|superroute)$"]'
            . '["route"~"^(bicycle|mtb|hiking|foot)$"][~"^(name|name:en|ref)$"~"River.*Trail.*",i]'
            . '(10.40000,20.90000,11.60000,21.35000);out tags bb;', $this->asked);
    }

    public function testTheLinesOfRoutesInTheOrderAskedFor(): void
    {
        $lines = $this->map(['elements' => [
            ['type' => 'relation', 'id' => 1, 'members' => [self::way(0.1, 0.2)]],
            // a route of two others, one of which is not in the answer
            ['type' => 'relation', 'id' => 2, 'members' => [
                ['type' => 'relation', 'ref' => 3, 'role' => ''],
                ['type' => 'relation', 'ref' => 404, 'role' => ''],
            ]],
            ['type' => 'relation', 'id' => 3, 'members' => [
                ['type' => 'node', 'ref' => 9, 'role' => 'guidepost', 'lat' => 1, 'lon' => 1],
                self::way(0.0, 0.05),
                self::way(0.05, 0.9, 'excursion'),
                self::way(0.05, 0.1),
            ]],
        ]])->lines([MapId::fromTrusted('relation/2'), MapId::fromTrusted('relation/1')]);

        self::assertSame([[[0.0, 0.0], [0.0, 0.05], [0.0, 0.1], [0.0, 0.2]]], $lines);
        self::assertSame(
            '[out:json][timeout:25];relation(id:2,1)->.a;(.a;rel(r.a););out geom;',
            $this->asked,
        );
    }

    public function testNoSuchRoute(): void
    {
        self::assertSame([], $this->map(['elements' => []])->lines([MapId::fromTrusted('relation/404')]));
        self::assertSame([], $this->map(['elements' => []])->find('river', new Area(0.0, 1.0, 0.0, 1.0)));
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function noAnswers(): iterable
    {
        yield 'busy' => [new MockResponse('', ['http_code' => 429])];
        yield 'not reached' => [new MockResponse('', ['error' => 'No route'])];
        yield 'a page' => [new MockResponse('<html>Too many requests</html>')];
        yield 'cut short' => [new MockResponse(json_encode(['elements' => [], 'remark' => 'timed out']))];
        yield 'too much' => [new MockResponse((static function (): iterable {
            for ($i = 0; $i < 21; $i++) {
                yield str_repeat(' ', 1_000_000);
            }
        })())];
    }

    #[DataProvider('noAnswers')]
    public function testNoAnswerIsNoList(MockResponse $response): void
    {
        $map = new OverpassRoutes(new MockHttpClient($response), 'https://map.example/api');

        $this->expectException(SourceUnavailable::class);

        $map->find('river', new Area(0.0, 1.0, 0.0, 1.0));
    }

    /** @param array<string, mixed> $answer */
    private function map(array $answer): OverpassRoutes
    {
        return new OverpassRoutes(new MockHttpClient(
            function (string $method, string $url, array $options) use ($answer): MockResponse {
                self::assertSame(['POST', 'https://map.example/api'], [$method, $url]);
                self::assertIsString($options['body']);
                parse_str($options['body'], $body);
                self::assertIsString($body['data'] ?? null);
                $this->asked = $body['data'];

                return new MockResponse(json_encode($answer));
            },
        ), 'https://map.example/api');
    }

    /** @return array<string, mixed> along the equator */
    private static function way(float $west, float $east, string $role = ''): array
    {
        return ['type' => 'way', 'ref' => 7, 'role' => $role, 'geometry' => [
            ['lat' => 0, 'lon' => $west],
            ['lat' => 0, 'lon' => $east],
        ]];
    }
}
