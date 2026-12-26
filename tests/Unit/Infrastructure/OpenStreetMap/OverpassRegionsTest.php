<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\OpenStreetMap;

use App\Domain\Country;
use App\Domain\CountryCode;
use App\Domain\RegionBorder;
use App\Domain\SourceUnavailable;
use App\Infrastructure\OpenStreetMap\Overpass;
use App\Infrastructure\OpenStreetMap\OverpassRegions;
use App\Tests\Support\InventedWorld;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** What is asked of OpenStreetMap, and what is made of its answer. */
final class OverpassRegionsTest extends TestCase
{
    private const string LINE = '{"type": "way", "geometry": [{"lat": 47, "lon": 18}, {"lat": 48, "lon": 18},'
        . ' {"lat": 48, "lon": 20}, {"lat": 47, "lon": 18}]}';

    private string $asked = '';

    /** @return iterable<string, array{string, string}> */
    public static function countries(): iterable
    {
        yield 'by its level' => ['FR', '[admin_level=6]["ISO3166-2"~"^FR-"]'];
        yield 'with some of another level' => ['BE', '["ISO3166-2"~"^(BE-BRU)$"]'];
        yield 'without codes' => ['XK', '[boundary=administrative][admin_level=5]'];
        yield 'not in the table' => ['JP', '[admin_level=4]["ISO3166-2"~"^JP-"]'];
    }

    #[DataProvider('countries')]
    public function testAsksForTheRegionsOfACountry(string $country, string $wanted): void
    {
        $regions = $this->source(self::region(7, '"name": "Eastshire"'))
            ->regionsOf(CountryCode::fromTrusted($country));

        self::assertSame(['relation/7 Eastshire'], self::named($regions));
        self::assertSame([[47.0, 18.0, 48.0, 18.0, 48.0, 20.0]], $regions[0]->outline->rings);
        self::assertStringContainsString($wanted, $this->asked);
        self::assertStringContainsString("[\"ISO3166-1\"=\"$country\"]", $this->asked);
    }

    public function testNamesInOtherLettersAreGivenInEnglish(): void
    {
        $regions = $this->source(
            self::region(1, '"name": "Източна област", "name:en": "East Province"'),
            self::region(2, '"name": "Østfjord (øst)", "name:en": "East Fjord"'),
            self::region(3, '"name": "Западна област"'),
        )->regionsOf(CountryCode::fromTrusted('JP'));

        self::assertSame(
            ['relation/1 East Province', 'relation/2 Østfjord (øst)', 'relation/3 Западна област'],
            self::named($regions),
        );
    }

    public function testOneNamedTwiceIsThereOnce(): void
    {
        $regions = $this->source(
            self::region(1, '"ISO3166-2": "FR-972", "name": "Island"'),
            self::region(2, '"ISO3166-2": "FR-972", "name": "Island"'),
        )->regionsOf(CountryCode::fromTrusted('FR'));

        self::assertSame(['relation/1 Island'], self::named($regions));
    }

    public function testATinyCountryHasNone(): void
    {
        self::assertSame([], $this->source()->regionsOf(CountryCode::fromTrusted('VA')));
        self::assertSame('', $this->asked);
    }

    public function testTheBorderOfAWholeCountry(): void
    {
        $country = new Country(CountryCode::fromTrusted('VA'), 'Vatican', InventedWorld::box(0.0, 1.0, 0.0, 1.0));

        $border = $this->source(self::region(1, '"name": "Vatican"'))->borderOf($country);

        self::assertSame([[47.0, 18.0, 48.0, 18.0, 48.0, 20.0]], $border->rings);
        self::assertStringContainsString('["ISO3166-1"="VA"]', $this->asked);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function failures(): iterable
    {
        yield 'busy' => [new MockResponse('', ['http_code' => 429])];
        yield 'no JSON' => [new MockResponse('<html>')];
        yield 'cut short' => [new MockResponse('{"elements": [' . self::region(1, '"name": "A"')
            . '], "remark": "timed out"}')];
        yield 'a border that is not closed' => [new MockResponse('{"elements": [{"type": "relation", "id": 1,'
            . ' "members": [{"type": "way", "geometry": [{"lat": 47, "lon": 18}, {"lat": 48, "lon": 18}]}],'
            . ' "tags": {"name": "A"}}]}')];
    }

    #[DataProvider('failures')]
    public function testAnAnswerThatIsNotAllIsNone(MockResponse $answer): void
    {
        $this->expectException(SourceUnavailable::class);

        new OverpassRegions(new Overpass(new MockHttpClient($answer), 'https://map.test/api'))
            ->regionsOf(CountryCode::fromTrusted('FR'));
    }

    private function source(string ...$regions): OverpassRegions
    {
        $answer = function (string $method, string $url, array $options) use ($regions): MockResponse {
            $this->asked = is_string($options['body'] ?? null) ? urldecode($options['body']) : '';

            return new MockResponse('{"elements": [' . implode(', ', $regions) . ']}');
        };

        return new OverpassRegions(new Overpass(new MockHttpClient($answer), 'https://map.test/api'));
    }

    private static function region(int $id, string $tags): string
    {
        return "{\"type\": \"relation\", \"id\": $id, \"members\": [" . self::LINE . "], \"tags\": {{$tags}}}";
    }

    /**
     * @param list<RegionBorder> $regions
     * @return list<string>
     */
    private static function named(array $regions): array
    {
        return array_map(
            static fn (RegionBorder $border): string => $border->region->id->asString() . ' ' . $border->region->name,
            $regions,
        );
    }
}
