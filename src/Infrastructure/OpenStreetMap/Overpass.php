<?php

declare(strict_types=1);

namespace App\Infrastructure\OpenStreetMap;

use App\Domain\SimplerLine;
use App\Domain\SourceUnavailable;
use Generator;
use JsonMachine\Exception\JsonMachineException;
use JsonMachine\Exception\PathNotFoundException;
use JsonMachine\Items;
use JsonMachine\JsonDecoder\ExtJsonDecoder;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\fread;
use function Safe\fwrite;
use function Safe\preg_match;
use function Safe\rewind;
use function Safe\stream_filter_append;
use function Safe\stream_filter_remove;
use function Safe\tmpfile;

/**
 * Named borders and places from a public Overpass API server. The data is under the ODbL: whoever shows it names
 * "© OpenStreetMap contributors".
 *
 * - **The answer** can have more than a gigabyte. It is saved first, compressed: reading its borders takes minutes,
 *   and the server does not wait that long. Then it is read one line of a border at a time, and each line is made
 *   simpler at once.
 * - **A list cut short** has a `remark` after its borders: SourceUnavailable.
 * - Nothing but what is written in the query is sent, and that is a country's code.
 */
final readonly class Overpass
{
    /** How exact the borders are: closer than a phone knows where it is. */
    private const float METERS = 50.0;

    /** What is read of the answer, in the order it comes in. */
    private const string ID = '/elements/-/id';
    private const string MEMBER = '/elements/-/members';
    private const string NAME = '/elements/-/tags/name';
    private const string ENGLISH = '/elements/-/tags/name:en';
    private const string CODE = '/elements/-/tags/ISO3166-2';
    /** Only a settlement has these: it is one point. */
    private const string LATITUDE = '/elements/-/lat';
    private const string LONGITUDE = '/elements/-/lon';
    private const string KIND = '/elements/-/tags/place';

    /** The roles of the point in the middle of a border, the better one first. */
    private const array CENTERS = ['admin_centre', 'label'];

    private const int SERVER_SECONDS = 180;
    private const int SERVER_BYTES = 1_073_741_824;
    /** Enough to hold a remark, which is a sentence. */
    private const int END_BYTES = 2000;
    private const int BYTES_AT_ONCE = 65_536;
    /** The fastest: borders are numbers and the same few words, and get about eight times smaller. */
    private const int COMPRESSION = 1;
    private const string USER_AGENT = 'personal-hub-explore/1.0';

    public function __construct(private HttpClientInterface $http, private string $url)
    {
    }

    /**
     * @param string $wanted which borders, in Overpass's language
     * @return Generator<int, MapBorder>
     * @throws SourceUnavailable also in the middle, when the answer turns out to be broken
     */
    public function borders(string $wanted): Generator
    {
        foreach ($this->read("{$wanted}out geom;") as $found) {
            if ($found instanceof MapBorder) {
                yield $found;
            }
        }
    }

    /**
     * The borders, and after the last one the settlements.
     *
     * @param string $borders which ones, in Overpass's language
     * @param string $places which settlements
     * @return Generator<int, MapBorder|MapPlace>
     * @throws SourceUnavailable also in the middle
     */
    public function bordersAndPlaces(string $borders, string $places): Generator
    {
        return $this->read("{$borders}out geom;{$places}out;");
    }

    /**
     * What is one point each, as the map has it.
     *
     * @param string $wanted which ones and how they are given, in Overpass's language
     * @return Generator<int, array<mixed>>
     * @throws SourceUnavailable also in the middle
     */
    public function elements(string $wanted): Generator
    {
        try {
            $elements = Items::fromIterable(self::chunks($this->saved($wanted)), [
                'pointer' => '/elements',
                'decoder' => new ExtJsonDecoder(true),
            ]);
            foreach ($elements as $element) {
                if (is_array($element)) {
                    yield $element;
                }
            }
        } catch (ExceptionInterface | JsonMachineException $exception) {
            throw new SourceUnavailable('OpenStreetMap did not give the places.', $exception);
        }
    }

    /**
     * @return Generator<int, MapBorder|MapPlace>
     * @throws SourceUnavailable
     */
    private function read(string $wanted): Generator
    {
        $parts = $lines = $centers = [];
        try {
            $items = Items::fromIterable(self::chunks($this->saved($wanted)), [
                'pointer' => [
                    self::ID, self::MEMBER, self::NAME, self::ENGLISH, self::CODE,
                    self::LATITUDE, self::LONGITUDE, self::KIND,
                ],
                'decoder' => new ExtJsonDecoder(true),
            ]);
            try {
                foreach ($items as $value) {
                    $part = $items->getMatchedJsonPointer();
                    if ($part === self::ID) {
                        $found = self::found($parts, $lines, $centers);
                        [$parts, $lines, $centers] = [[self::ID => $value], [], []];
                        if ($found !== null) {
                            yield $found;
                        }
                    } elseif ($part !== self::MEMBER) {
                        $parts[$part] = $value;
                    } elseif (is_array($value)) {
                        $line = self::line($value);
                        if ($line !== null) {
                            $lines[] = SimplerLine::of($line, self::METERS);
                        }
                        $role = $value['role'] ?? null;
                        if (is_string($role) && in_array($role, self::CENTERS, true)) {
                            $centers[$role] ??= self::position($value['lat'] ?? null, $value['lon'] ?? null);
                        }
                    }
                }
            } catch (PathNotFoundException) {
                // read to its end, and it has no border at all
            }
            $found = self::found($parts, $lines, $centers);
            if ($found !== null) {
                yield $found;
            }
        } catch (ExceptionInterface | JsonMachineException $exception) {
            throw new SourceUnavailable('OpenStreetMap did not give the borders.', $exception);
        }
    }

    /**
     * The whole answer in a file of its own, compressed; it is gone when nobody holds it any more.
     *
     * @return resource
     * @throws SourceUnavailable
     */
    private function saved(string $wanted)
    {
        $response = $this->http->request('POST', $this->url, [
            'body' => ['data' => sprintf(
                '[out:json][timeout:%d][maxsize:%d];%s',
                self::SERVER_SECONDS,
                self::SERVER_BYTES,
                $wanted,
            )],
            'headers' => ['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'],
            'timeout' => self::SERVER_SECONDS + 10,
            'buffer' => false,
        ]);
        $status = $response->getStatusCode();
        if ($status !== 200) {
            throw new SourceUnavailable("OpenStreetMap answered $status.");
        }
        $file = tmpfile();
        $compressing = stream_filter_append($file, 'zlib.deflate', STREAM_FILTER_WRITE, self::COMPRESSION);
        $end = '';
        foreach ($this->http->stream($response, self::SERVER_SECONDS + 10) as $chunk) {
            $text = $chunk->getContent();
            fwrite($file, $text);
            // where a `remark` stands
            $end = substr($end . $text, -self::END_BYTES);
        }
        stream_filter_remove($compressing);
        if (str_contains($end, '"remark"')) {
            throw new SourceUnavailable('OpenStreetMap did not give the whole list.');
        }

        return $file;
    }

    /**
     * What `saved` wrote.
     *
     * @param resource $file
     * @return Generator<int, string>
     */
    private static function chunks($file): Generator
    {
        rewind($file);
        stream_filter_append($file, 'zlib.inflate', STREAM_FILTER_READ);
        while (!feof($file)) {
            $text = fread($file, self::BYTES_AT_ONCE);
            if ($text !== '') {
                yield $text;
            }
        }
    }

    /**
     * @param array<string, mixed> $parts by where they stand in the answer
     * @param list<list<array{float, float}>> $lines
     * @param array<string, ?array{float, float}> $centers by role
     */
    private static function found(array $parts, array $lines, array $centers): MapBorder|MapPlace|null
    {
        $id = $parts[self::ID] ?? null;
        $name = $parts[self::NAME] ?? null;
        $english = $parts[self::ENGLISH] ?? null;
        $code = $parts[self::CODE] ?? null;
        if (!is_int($id) || !is_string($name)) {
            return null;
        }
        // the name in the country's language, unless its letters are not Latin ones
        $isLatin = preg_match('/^[\p{Latin}\P{L}]+$/u', $name) === 1;
        $name = !$isLatin && is_string($english) ? $english : $name;
        if (isset($parts[self::LATITUDE])) {
            $kind = $parts[self::KIND] ?? null;
            $position = self::position($parts[self::LATITUDE], $parts[self::LONGITUDE] ?? null);

            return is_string($kind) && $position !== null ? new MapPlace($name, $kind, $position) : null;
        }

        return new MapBorder(
            "relation/$id",
            $name,
            is_string($code) ? $code : null,
            new BorderLines($lines),
            $centers[self::CENTERS[0]] ?? $centers[self::CENTERS[1]] ?? null,
        );
    }

    /** @return ?array{float, float} */
    private static function position(mixed $latitude, mixed $longitude): ?array
    {
        return is_numeric($latitude) && is_numeric($longitude) ? [(float) $latitude, (float) $longitude] : null;
    }

    /**
     * @param array<mixed> $member
     * @return ?list<array{float, float}> null: not a line of the border, such as the place of the town hall
     */
    private static function line(array $member): ?array
    {
        if (($member['type'] ?? null) !== 'way' || !is_array($member['geometry'] ?? null)) {
            return null;
        }
        $line = [];
        foreach ($member['geometry'] as $place) {
            $corner = is_array($place) ? self::position($place['lat'] ?? null, $place['lon'] ?? null) : null;
            if ($corner !== null) {
                $line[] = $corner;
            }
        }

        return $line;
    }
}
