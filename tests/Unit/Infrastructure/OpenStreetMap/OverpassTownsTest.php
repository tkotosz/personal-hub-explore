<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\OpenStreetMap;

use App\Domain\CountryCode;
use App\Domain\SourceUnavailable;
use App\Domain\TownOnMap;
use App\Infrastructure\OpenStreetMap\Overpass;
use App\Infrastructure\OpenStreetMap\OverpassTowns;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** Overpass's answers as its documentation describes them, made up. */
final class OverpassTownsTest extends TestCase
{
    private string $asked = '';

    /** @return iterable<string, array{string, string}> */
    public static function countries(): iterable
    {
        yield 'by its level' => ['IS', '[boundary=administrative][name][admin_level=6];'];
        yield 'by a code' => ['DE', '["de:amtlicher_gemeindeschluessel"~"^[0-9]{8}$"];'];
        yield 'by two levels' => ['SK', '[admin_level~"^[58]$"];'];
        yield 'not in the table' => ['JP', '[admin_level=8];'];
    }

    #[DataProvider('countries')]
    public function testAsksForTheTownsOfACountry(string $country, string $wanted): void
    {
        $towns = $this->townsOf($country, self::border(1, 'Riverton', 47.5));

        self::assertCount(1, $towns);
        self::assertSame('relation/1', $towns[0]->id->asString());
        self::assertTrue($towns[0]->outline->holds(47.55, 19.05));
        self::assertStringContainsString("[\"ISO3166-1\"=\"$country\"]", $this->asked);
        self::assertStringContainsString($wanted . 'out geom;node(area.c)[name][place', $this->asked);
        self::assertStringEndsWith('out;', $this->asked);
    }

    public function testNames(): void
    {
        $towns = $this->townsOf(
            'HR',
            self::border(1, 'Općina Lakeside', 47.5),
            self::border(2, 'Gradville', 47.6),
            self::border(3, 'Източна', 47.7, ['name:en' => 'East']),
            self::border(5, 'Δήμος Α', 47.8, ['name:en' => 'Municipality of Westport']),
            self::border(6, 'Δήμος Β', 47.9, ['name:en' => 'North Harbor Municipality']),
            self::border(7, 'Град В', 48.0, ['name:en' => 'City of Millbrook']),
            ['type' => 'relation', 'id' => 4, 'tags' => ['name' => 'Without a closed border']],
        );

        self::assertSame(
            ['Lakeside', 'Gradville', 'East', 'Westport', 'North Harbor', 'Millbrook'],
            array_map(static fn (TownOnMap $town): string => $town->name, $towns),
        );
    }

    public function testTheCenterIsTheOneTheMapNamesElseThePlaceInside(): void
    {
        $towns = $this->townsOf(
            'SI',
            self::border(1, 'Riverton', 47.5, center: 47.52),
            self::border(2, 'Lakeside / Seeheim', 47.6),
            self::border(3, 'Three Hills', 47.7),
            self::border(4, 'Emptyford', 47.8),
            self::border(5, 'Officeless', 47.9, center: 48.9),
            self::place('Riverton', 'town', 47.59),
            self::place('Bigger', 'town', 47.61),
            self::place('Seeheim', 'hamlet', 47.62),
            self::place('Upper Hill', 'hamlet', 47.71),
            self::place('Lower Hill', 'village', 47.72),
            self::place('Middle Hill', 'suburb', 47.73),
            self::place('Three Hills', 'city', 48.5),
        );

        $centers = [];
        foreach ($towns as $town) {
            $centers[$town->name] = $town->center[0] ?? null;
        }
        self::assertSame([
            'Riverton' => 47.52,
            'Lakeside / Seeheim' => 47.62,
            'Three Hills' => 47.72,
            'Emptyford' => null,
            'Officeless' => null,
        ], $centers);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function failures(): iterable
    {
        yield 'busy' => [new MockResponse('', ['http_code' => 504])];
        yield 'cut short' => [new MockResponse('{"elements": [' . json_encode(self::border(1, 'A', 47.5))
            . '], "remark": "timed out"}')];
        yield 'none at all' => [new MockResponse('{"elements": []}')];
    }

    #[DataProvider('failures')]
    public function testAnAnswerThatIsNotAllIsNone(MockResponse $answer): void
    {
        $this->expectException(SourceUnavailable::class);

        iterator_to_array(new OverpassTowns(new Overpass(new MockHttpClient($answer), 'https://map.test/api'))
            ->townsOf(CountryCode::fromTrusted('SI')));
    }

    /**
     * @param array<string, mixed> ...$elements
     * @return list<TownOnMap>
     */
    private function townsOf(string $country, array ...$elements): array
    {
        $answer = function (string $method, string $url, array $options) use ($elements): MockResponse {
            $this->asked = is_string($options['body'] ?? null) ? urldecode($options['body']) : '';

            return new MockResponse(json_encode(['elements' => array_values($elements)]));
        };
        $http = new MockHttpClient($answer);

        return iterator_to_array(
            new OverpassTowns(new Overpass($http, 'https://map.test/api'))->townsOf(CountryCode::fromTrusted($country)),
            false,
        );
    }

    /**
     * A square of a tenth of a degree.
     *
     * @param array<string, string> $tags
     * @return array<string, mixed>
     */
    private static function border(int $id, string $name, float $south, array $tags = [], ?float $center = null): array
    {
        $corner = static fn (float $north, float $lon): array => ['lat' => $south + $north, 'lon' => $lon];

        return ['type' => 'relation', 'id' => $id, 'members' => [
            ...($center === null ? [] : [
                ['type' => 'node', 'role' => 'admin_centre', 'lat' => $center, 'lon' => 19.05],
            ]),
            ['type' => 'way', 'role' => 'outer', 'geometry' => [
                $corner(0.0, 19.0), $corner(0.1, 19.0), $corner(0.1, 19.1), $corner(0.0, 19.1), $corner(0.0, 19.0),
            ]],
        ], 'tags' => ['name' => $name, ...$tags]];
    }

    /** @return array<string, mixed> */
    private static function place(string $name, string $kind, float $latitude): array
    {
        return [
            'type' => 'node',
            'id' => 1,
            'lat' => $latitude,
            'lon' => 19.05,
            'tags' => ['name' => $name, 'place' => $kind],
        ];
    }
}
