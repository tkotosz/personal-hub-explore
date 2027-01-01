<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Hub;

use App\Domain\EncodedLine;
use App\Domain\RecordingUnavailable;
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

    /** The duration leaves the pauses out: when one was over is only what its service says. */
    public function testActivities(): void
    {
        $activity = static fn (string $id, ?string $endedAt): array => [
            'id' => $id,
            'sport' => 'cycling',
            'startedAt' => '2026-05-01T08:00:00.000Z',
            'endedAt' => $endedAt,
            'durationSeconds' => 3600,
            'distanceMeters' => 20000.5,
            'isOffSite' => true,
        ];
        $traces = $this->traces(['activityOverview' => [
            $activity('a1', '2026-05-01T16:00:00.000Z'),
            $activity('not known yet', null),
            $activity('over before it began', '2026-05-01T07:59:59.000Z'),
        ]]);
        $trace = static fn (string $id, ?string $endedAt): Trace => new Trace(
            Source::Activity,
            $id,
            new DateTimeImmutable('2026-05-01T08:00:00Z'),
            'cycling',
            [],
            '3600 20000.5',
            $endedAt === null ? null : new DateTimeImmutable($endedAt),
            true,
        );

        self::assertEquals([
            $trace('a1', '2026-05-01T16:00:00Z'),
            $trace('not known yet', null),
            $trace('over before it began', '2026-05-01T08:00:00Z'),
        ], [...$traces->all(Source::Activity)]);
        self::assertIsString($this->asked[0]['body'] ?? null);
        self::assertStringContainsString(' endedAt ', $this->asked[0]['body']);
        self::assertStringContainsString('Bearer secret', json_encode($this->asked[0]['headers'] ?? null));
    }

    public function testWhatAnActivityRecorded(): void
    {
        $point = static fn (string $time, ?float $latitude, ?float $longitude, ?float $height = null): array => [
            'time' => "2026-05-01T$time.000Z",
            'latitude' => $latitude,
            'longitude' => $longitude,
            'elevationMeters' => $height,
        ];
        $traces = $this->traces(['activity' => ['route' => [EncodedLine::of([[10.5, 20.5]])], 'track' => ['points' => [
            $point('08:00:00', 10.5, 20.5),
            $point('08:00:01', null, null),
            $point('08:00:02', 10.5001, 20.5, 437.2),
            $point('08:30:00', 10.6, 20.5),
        ]]]]);
        $start = new DateTimeImmutable('2026-05-01T08:00:00Z')->getTimestamp();

        self::assertSame(
            [
                [[10.5, 20.5, $start, null], [10.5001, 20.5, $start + 2, 437.2]],
                [[10.6, 20.5, $start + 1800, null]],
            ],
            $traces->linesOf('a1'),
        );
        self::assertIsString($this->asked[0]['body'] ?? null);
        self::assertStringContainsString('"id":"a1"', $this->asked[0]['body']);
    }

    public function testNoRecordingAndNotYetAreNotTheSame(): void
    {
        $traces = $this->traces(
            ['activity' => ['route' => [], 'track' => null]],
            ['activity' => ['route' => null, 'track' => null]],
            ['activity' => null],
        );

        self::assertSame([], $traces->linesOf('indoor'));
        self::assertNull($traces->linesOf('not read yet'));
        self::assertNull($traces->linesOf('deleted just now'));
    }

    public function testARecordingThatCannotBeReadNowIsTheOnlyOne(): void
    {
        $traces = $this->traces(['activity' => ['route' => [EncodedLine::of([[10.5, 20.5]])], 'track' => null]]);
        $this->expectException(RecordingUnavailable::class);

        $traces->linesOf('a1');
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
        self::assertSame([[[10.0, 20.5, $photos[0]->at->getTimestamp()]]], $photos[0]->lines);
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
            . ' "startedAt": "soon", "durationSeconds": 1, "distanceMeters": 1, "isOffSite": false}]}}')];
        yield 'whether it is kept off the site is not said' => [new MockResponse('{"data": {"activityOverview": ['
            . '{"id": "a", "sport": "yoga", "startedAt": "2026-05-01T08:00:00.000Z", "durationSeconds": 1,'
            . ' "distanceMeters": 1}]}}')];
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
