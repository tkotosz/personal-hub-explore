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

use function Safe\preg_match;

/**
 * Named borders from a public Overpass API server. The data is under the ODbL: whoever shows it names
 * "© OpenStreetMap contributors".
 *
 * - **The answer** can have a hundred megabytes, so it is read as it comes, one line of a border at a time, and
 *   each line is made simpler at once.
 * - **A list cut short** has a `remark` after its borders: SourceUnavailable at the end.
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

    private const int SERVER_SECONDS = 180;
    private const int SERVER_BYTES = 1_073_741_824;
    /** Enough to hold a remark, which is a sentence. */
    private const int END_BYTES = 2000;
    private const string USER_AGENT = 'personal-hub-explore/1.0';

    public function __construct(private HttpClientInterface $http, private string $url)
    {
    }

    /**
     * @param string $wanted which borders, in Overpass's language
     * @return Generator<int, MapBorder>
     * @throws SourceUnavailable also in the middle, when the map does not answer with the whole list
     */
    public function borders(string $wanted): Generator
    {
        $end = '';
        $parts = $lines = [];
        try {
            $chunks = $this->chunks($wanted, $end);
            $items = Items::fromIterable($chunks, [
                'pointer' => [self::ID, self::MEMBER, self::NAME, self::ENGLISH, self::CODE],
                'decoder' => new ExtJsonDecoder(true),
            ]);
            try {
                foreach ($items as $value) {
                    $part = $items->getMatchedJsonPointer();
                    if ($part === self::ID) {
                        $border = self::border($parts, $lines);
                        [$parts, $lines] = [[self::ID => $value], []];
                        if ($border !== null) {
                            yield $border;
                        }
                    } elseif ($part !== self::MEMBER) {
                        $parts[$part] = $value;
                    } elseif (is_array($value)) {
                        $line = self::line($value);
                        if ($line !== null) {
                            $lines[] = SimplerLine::of($line, self::METERS);
                        }
                    }
                }
            } catch (PathNotFoundException) {
                // read to its end, and it has no border at all
            }
            $border = self::border($parts, $lines);
            if ($border !== null) {
                yield $border;
            }
            // what comes after the borders, up to the last byte
            while ($chunks->valid()) {
                $chunks->next();
            }
        } catch (ExceptionInterface | JsonMachineException $exception) {
            throw new SourceUnavailable('OpenStreetMap did not give the borders.', $exception);
        }
        if (str_contains($end, '"remark"')) {
            throw new SourceUnavailable('OpenStreetMap did not give the whole list of borders.');
        }
    }

    /**
     * The answer as it comes.
     *
     * @param string $end filled with its last part, where a `remark` stands
     * @return Generator<int, string>
     */
    private function chunks(string $wanted, string &$end): Generator
    {
        $response = $this->http->request('POST', $this->url, [
            'body' => ['data' => sprintf(
                '[out:json][timeout:%d][maxsize:%d];%sout geom;',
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
        foreach ($this->http->stream($response, self::SERVER_SECONDS + 10) as $chunk) {
            $text = $chunk->getContent();
            if ($text !== '') {
                $end = substr($end . $text, -self::END_BYTES);
                yield $text;
            }
        }
    }

    /**
     * @param array<string, mixed> $parts by where they stand in the answer
     * @param list<list<array{float, float}>> $lines
     */
    private static function border(array $parts, array $lines): ?MapBorder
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

        return new MapBorder(
            "relation/$id",
            !$isLatin && is_string($english) ? $english : $name,
            is_string($code) ? $code : null,
            new BorderLines($lines),
        );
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
            $latitude = is_array($place) ? $place['lat'] ?? null : null;
            $longitude = is_array($place) ? $place['lon'] ?? null : null;
            if (is_numeric($latitude) && is_numeric($longitude)) {
                $line[] = [(float) $latitude, (float) $longitude];
            }
        }

        return $line;
    }
}
