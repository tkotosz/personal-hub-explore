<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\OpenStreetMap;

use App\Domain\CountryCode;
use App\Domain\FoundOnMap;
use App\Domain\MapId;
use App\Domain\Position;
use App\Domain\SourceUnavailable;
use App\Infrastructure\OpenStreetMap\Nominatim;
use App\Infrastructure\OpenStreetMap\Pace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;
use function Safe\tempnam;
use function Safe\unlink;

/** What is asked of OpenStreetMap's search, and what is made of its answer. */
final class NominatimTest extends TestCase
{
    private const array FALLS = [
        'osm_type' => 'way',
        'osm_id' => 1,
        'type' => 'waterfall',
        'name' => 'Silver Falls',
        'display_name' => 'Silver Falls, Northtown, Westland',
        'lat' => '11.5',
        'lon' => '21.0',
        'address' => ['country_code' => 'xw'],
    ];

    private string $file = '';

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'pace');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testAsksForAPlace(): void
    {
        $asked = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$asked) {
            $asked = [$method, $url, $options['headers']];

            return new MockResponse(json_encode([self::FALLS]));
        });

        $found = $this->search($http)->find('silver falls', CountryCode::fromTrusted('XW'));

        self::assertEquals([new FoundOnMap(
            MapId::fromTrusted('way/1'),
            'Silver Falls',
            'Silver Falls, Northtown, Westland',
            'waterfall',
            Position::fromTrusted(11.5, 21.0),
            CountryCode::fromTrusted('XW'),
        )], $found);
        self::assertSame('GET', $asked[0] ?? null);
        self::assertSame('https://map.example/search?q=silver%20falls&format=jsonv2&addressdetails=1'
            . '&accept-language=en&limit=10&countrycodes=xw', $asked[1] ?? null);
        self::assertIsArray($asked[2] ?? null);
        self::assertContains('User-Agent: personal-hub-explore/1.0', $asked[2]);
    }

    public function testWhatHasNoNameIsLeftOut(): void
    {
        $http = new MockHttpClient(new MockResponse(json_encode([
            [...self::FALLS, 'name' => ''],
            [...self::FALLS, 'lat' => 'north'],
            'nothing',
            [...self::FALLS, 'address' => []],
        ])));

        $found = $this->search($http)->find('silver falls', null);

        self::assertCount(1, $found);
        self::assertNull($found[0]->country);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function noAnswers(): iterable
    {
        yield 'refused' => [new MockResponse('Too many', ['http_code' => 429])];
        yield 'not JSON' => [new MockResponse('<html>')];
        yield 'no connection' => [new MockResponse('', ['error' => 'No route'])];
    }

    #[DataProvider('noAnswers')]
    public function testNoAnswer(MockResponse $response): void
    {
        $this->expectException(SourceUnavailable::class);

        $this->search(new MockHttpClient($response))->find('silver falls', null);
    }

    public function testOneAfterTheOther(): void
    {
        $pace = new Pace($this->file, 0.1);
        $start = microtime(true);

        $pace->wait();
        $first = microtime(true) - $start;
        $pace->wait();
        $pace->wait();

        self::assertLessThan(0.09, $first);
        self::assertGreaterThanOrEqual(0.19, microtime(true) - $start);
    }

    private function search(MockHttpClient $http): Nominatim
    {
        return new Nominatim($http, 'https://map.example/search', new Pace($this->file, 0.0));
    }
}
