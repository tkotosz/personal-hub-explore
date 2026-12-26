<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Hub;

use App\Domain\EncodedLine;
use App\Domain\Source;
use App\Domain\SourceUnavailable;
use App\Domain\Trace;
use App\Infrastructure\Hub\HubTraces;
use App\Infrastructure\Hub\Subgraph;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** The activities and the photos read from the answers of their services. */
final class HubTracesTest extends TestCase
{
    /** @var list<array<mixed>> the requests' options */
    private array $asked = [];

    public function testActivities(): void
    {
        $traces = $this->traces(['activityOverview' => [
            [
                'id' => 'a1',
                'sport' => 'cycling',
                'startedAt' => '2026-05-01T08:00:00.000Z',
                'route' => [EncodedLine::of([[10.5, 20.5], [10.6, 20.6]]), EncodedLine::of([[11.0, 21.0]])],
            ],
            ['id' => 'a2', 'sport' => 'yoga', 'startedAt' => '2026-05-02T08:00:00.000Z', 'route' => null],
        ]]);

        self::assertEquals([
            new Trace(Source::Activity, 'a1', new DateTimeImmutable('2026-05-01T08:00:00Z'), 'cycling', [
                [[10.5, 20.5], [10.6, 20.6]],
                [[11.0, 21.0]],
            ]),
            new Trace(Source::Activity, 'a2', new DateTimeImmutable('2026-05-02T08:00:00Z'), 'yoga', []),
        ], [...$traces->all(Source::Activity)]);
        self::assertStringContainsString('Bearer secret', json_encode($this->asked[0]['headers'] ?? null));
    }

    public function testPhotosPageByPage(): void
    {
        $page = static fn (string $id, ?array $position, ?string $next): array => ['photos' => [
            'nodes' => [['id' => $id, 'takenAt' => '2026-05-01T08:00:00.000Z', 'position' => $position]],
            'pageInfo' => ['hasNextPage' => $next !== null, 'endCursor' => $next],
        ]];
        $traces = $this->traces(
            $page('p1', ['latitude' => 10, 'longitude' => 20.5], 'next'),
            $page('p2', null, 'last'),
            $page('p3', ['latitude' => 11.5, 'longitude' => 21], null),
        );

        $photos = [...$traces->all(Source::Photo)];

        self::assertSame(['p1', 'p3'], array_column($photos, 'id'), 'one without a position is left out');
        self::assertSame([[[10.0, 20.5]]], $photos[0]->lines);
        self::assertNull($photos[0]->sport);
        self::assertIsString($this->asked[2]['body'] ?? null);
        self::assertStringContainsString('"after":"last"', $this->asked[2]['body']);
    }

    public function testThePhotosAreOthersAfterAnImport(): void
    {
        $imports = static fn (?string $finishedAt): array => ['photoImports' => [
            ['id' => 'i2', 'finishedAt' => $finishedAt],
            ['id' => 'i1', 'finishedAt' => '2026-05-01T08:00:00.000Z'],
        ]];
        $traces = $this->traces($imports(null), $imports('2026-05-02T08:00:00.000Z'), ['photoImports' => []]);

        self::assertSame('i1 2026-05-01T08:00:00.000Z', $traces->photosVersion(), 'one that runs does not count');
        self::assertSame('i2 2026-05-02T08:00:00.000Z', $traces->photosVersion());
        self::assertSame('', $traces->photosVersion());
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function failures(): iterable
    {
        yield 'down' => [new MockResponse('', ['http_code' => 502])];
        yield 'an error' => [new MockResponse('{"errors": [{"message": "No"}], "data": null}')];
        yield 'something else' => [new MockResponse('{"data": {"activityOverview": [{"id": 1}]}}')];
        yield 'no time' => [new MockResponse('{"data": {"activityOverview": [{"id": "a", "sport": "yoga",'
            . ' "startedAt": "soon", "route": null}]}}')];
    }

    #[DataProvider('failures')]
    public function testAnAnswerThatIsNoneIsUnavailable(MockResponse $answer): void
    {
        $subgraph = new Subgraph(new MockHttpClient($answer), 'http://service.test', 'secret');
        $this->expectException(SourceUnavailable::class);

        iterator_to_array(new HubTraces($subgraph, $subgraph)->all(Source::Activity));
    }

    /** @param array<string, mixed> ...$answers */
    private function traces(array ...$answers): HubTraces
    {
        $subgraph = new Subgraph(
            new MockHttpClient(function (string $method, string $url, array $options) use (&$answers): MockResponse {
                $this->asked[] = $options;

                return new MockResponse(json_encode(['data' => array_shift($answers)]));
            }),
            'http://service.test',
            'secret',
        );

        return new HubTraces($subgraph, $subgraph);
    }
}
