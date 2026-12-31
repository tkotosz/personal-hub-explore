<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\OpenStreetMap;

use App\Domain\CountryCode;
use App\Domain\Peak;
use App\Domain\SourceUnavailable;
use App\Infrastructure\OpenStreetMap\Overpass;
use App\Infrastructure\OpenStreetMap\OverpassPeaks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** Overpass's answers as its documentation describes them, made up. */
final class OverpassPeaksTest extends TestCase
{
    public function testReadsNamedPeaksAndPasses(): void
    {
        $asked = '';
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$asked) {
            $body = $options['body'] ?? '';
            $asked = $method . ' ' . $url . ' ' . (is_string($body) ? urldecode($body) : '');

            return new MockResponse(self::answer(
                ['id' => 1, 'lat' => 10.5, 'lon' => 21, 'tags' => ['natural' => 'peak', 'name' => 'A', 'ele' => '437']],
                ['id' => 2, 'lat' => 10.6, 'lon' => 21.1, 'tags' => ['natural' => 'volcano', 'name' => 'B']],
                ['id' => 3, 'lat' => 10.7, 'lon' => 21.2, 'tags' => ['natural' => 'saddle', 'name' => 'C']],
                ['id' => 4, 'lat' => 10.8, 'lon' => 21.3, 'tags' => ['mountain_pass' => 'yes', 'name' => 'D']],
                ['id' => 5, 'lat' => 10.8, 'lon' => 21.3, 'tags' => ['natural' => 'peak']],
                ['id' => 6, 'tags' => ['natural' => 'peak', 'name' => 'No place']],
                ['id' => 4, 'lat' => 10.8, 'lon' => 21.3, 'tags' => ['mountain_pass' => 'yes', 'name' => 'D']],
            ));
        });

        $peaks = self::read($http);

        self::assertSame(
            [['node/1', 'peak', 'A', 437], ['node/2', 'peak', 'B', null], ['node/3', 'pass', 'C', null],
                ['node/4', 'pass', 'D', null]],
            array_map(static fn (Peak $peak): array => [
                $peak->id->asString(),
                $peak->kind->value,
                $peak->name,
                $peak->elevation,
            ], $peaks),
        );
        self::assertSame(21.0, $peaks[0]->position->longitude);
        self::assertStringStartsWith('POST https://map.test/api data=', $asked);
        self::assertStringContainsString('area["ISO3166-1"="XW"]', $asked);
    }

    /** @return iterable<string, array{string, ?int}> */
    public static function heights(): iterable
    {
        yield 'meters' => ['437', 437];
        yield 'with decimals' => ['437.6', 438];
        yield 'with a comma' => ['437,4', 437];
        yield 'with the unit' => ['437 m', 437];
        yield 'below the sea' => ['-12', -12];
        yield 'feet' => ["1200'", null];
        yield 'words' => ['about 400', null];
    }

    #[DataProvider('heights')]
    public function testReadsTheHeightAsPeopleWriteIt(string $written, ?int $meters): void
    {
        $peaks = self::read(new MockHttpClient(new MockResponse(self::answer(
            ['id' => 1, 'lat' => 1, 'lon' => 19, 'tags' => ['natural' => 'peak', 'name' => 'A', 'ele' => $written]],
        ))));

        self::assertSame($meters, $peaks[0]->elevation);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function badAnswers(): iterable
    {
        yield 'busy' => [new MockResponse('at capacity', ['http_code' => 504])];
        yield 'down' => [new MockResponse('', ['error' => 'no route'])];
        yield 'not JSON' => [new MockResponse('<html>')];
        yield 'cut short' => [new MockResponse(
            '{"elements": [{"id": 1, "lat": 1, "lon": 19, "tags": {"natural": "peak", "name": "A"}}],'
            . ' "remark": "runtime error: timed out"}',
        )];
        yield 'nothing' => [new MockResponse('{"elements": []}')];
    }

    #[DataProvider('badAnswers')]
    public function testAnythingButAWholeListIsUnavailable(MockResponse $answer): void
    {
        $this->expectException(SourceUnavailable::class);

        self::read(new MockHttpClient($answer));
    }

    /** @return list<Peak> */
    private static function read(MockHttpClient $http): array
    {
        return new OverpassPeaks(new Overpass($http, 'https://map.test/api'))->peaksOf(CountryCode::fromTrusted('XW'));
    }

    /** @param array<string, mixed> ...$elements */
    private static function answer(array ...$elements): string
    {
        return json_encode(['version' => 0.6, 'elements' => array_values($elements)]);
    }
}
