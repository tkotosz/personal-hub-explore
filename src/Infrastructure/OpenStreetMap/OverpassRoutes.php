<?php

declare(strict_types=1);

namespace App\Infrastructure\OpenStreetMap;

use App\Domain\Area;
use App\Domain\MapId;
use App\Domain\MapRoutes;
use App\Domain\RouteOnMap;
use App\Domain\SimplerLine;
use App\Domain\SourceUnavailable;
use JsonMachine\Exception\JsonMachineException;
use JsonMachine\Exception\PathNotFoundException;
use JsonMachine\Items;
use JsonMachine\JsonDecoder\ExtJsonDecoder;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\preg_replace;

/**
 * The marked routes from a public Overpass API server. The data is under the ODbL: whoever shows it names
 * "© OpenStreetMap contributors". Only the words, the area and the ids asked for are sent.
 */
final readonly class OverpassRoutes implements MapRoutes
{
    private const string TYPES = '^(bicycle|mtb|hiking|foot)$';
    private const int MOST = 50;
    private const int SECONDS = 25;
    private const int MOST_BYTES = 20_000_000;
    /** The pieces are made simpler as they come, so that a long route fits into the memory. */
    private const float TOLERANCE_METERS = 3.0;
    /** Ways beside the route: a detour to a sight, the way from the station. */
    private const array BESIDE = ['alternative', 'alternate', 'excursion', 'approach', 'connection', 'link'];
    private const string USER_AGENT = 'personal-hub-explore/1.0';

    public function __construct(private HttpClientInterface $http, private string $url)
    {
    }

    public function find(string $words, Area $area): array
    {
        // Letters and digits only: nothing else can be written into the question, and "EuroVelo-6" finds "EuroVelo 6".
        $pattern = preg_replace('/[^\p{L}\p{N}]+/u', '.*', $words);
        $box = implode(',', array_map(
            static fn (float $degrees): string => sprintf('%.5F', $degrees),
            [$area->south, $area->west, $area->north, $area->east],
        ));
        $answer = $this->ask(
            'relation["type"~"^(route|superroute)$"]["route"~"' . self::TYPES . '"]'
            . "[~\"^(name|name:en|ref)$\"~\"$pattern\",i]($box);out tags bb;",
        );
        $routes = [];
        try {
            foreach (self::elements($answer, ['/elements']) as $element) {
                $route = is_array($element) ? self::route($element) : null;
                if ($route !== null) {
                    $routes[] = $route;
                }
            }
        } catch (JsonMachineException $exception) {
            throw new SourceUnavailable('OpenStreetMap did not give the routes.', $exception);
        }
        usort($routes, static fn (RouteOnMap $a, RouteOnMap $b): int => strnatcasecmp($a->name, $b->name));

        return array_slice($routes, 0, self::MOST);
    }

    public function lines(array $ids): array
    {
        $numbers = array_map(static fn (MapId $id): string => explode('/', $id->asString())[1], $ids);
        // a long route is a relation of the routes it is made of
        $answer = $this->ask(sprintf('relation(id:%s)->.a;(.a;rel(r.a););out geom;', implode(',', $numbers)));
        /** @var array<int, list<list<array{float, float}>|int>> $members its lines and its parts, in order */
        $members = [];
        $current = 0;
        try {
            $items = self::elements($answer, ['/elements/-/id', '/elements/-/members']);
            foreach ($items as $value) {
                if (is_int($value)) {
                    $current = $value;
                } elseif (is_array($value) && !in_array($value['role'] ?? '', self::BESIDE, true)) {
                    $part = self::part($value);
                    if ($part !== null) {
                        $members[$current][] = $part;
                    }
                }
            }
        } catch (PathNotFoundException) {
            // a list without a route in it
            return [];
        } catch (JsonMachineException $exception) {
            throw new SourceUnavailable('OpenStreetMap did not give the routes.', $exception);
        }
        $pieces = [];
        foreach ($numbers as $number) {
            foreach ($members[(int) $number] ?? [] as $part) {
                // the parts of a part are not asked for
                foreach (is_int($part) ? $members[$part] ?? [] : [$part] as $piece) {
                    if (is_array($piece)) {
                        $pieces[] = $piece;
                    }
                }
            }
        }

        return JoinedLines::of($pieces);
    }

    /** @throws SourceUnavailable */
    private function ask(string $question): string
    {
        $answer = '';
        try {
            $response = $this->http->request('POST', $this->url, [
                'body' => ['data' => sprintf('[out:json][timeout:%d];%s', self::SECONDS, $question)],
                'headers' => ['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'],
                'timeout' => self::SECONDS,
                'max_duration' => self::SECONDS + 5,
                'buffer' => false,
            ]);
            if ($response->getStatusCode() !== 200) {
                throw new SourceUnavailable("OpenStreetMap answered {$response->getStatusCode()}.");
            }
            foreach ($this->http->stream($response) as $chunk) {
                $answer .= $chunk->getContent();
                if (strlen($answer) > self::MOST_BYTES) {
                    $response->cancel();
                    throw new SourceUnavailable('OpenStreetMap gave more than can be read.');
                }
            }
        } catch (ExceptionInterface $exception) {
            throw new SourceUnavailable('OpenStreetMap did not answer.', $exception);
        }
        // an answer cut short says so at its end
        if (str_contains(substr($answer, -2000), '"remark"')) {
            throw new SourceUnavailable('OpenStreetMap did not give all of it.');
        }

        return $answer;
    }

    /**
     * @param list<string> $pointers
     * @return iterable<mixed>
     */
    private static function elements(string $answer, array $pointers): iterable
    {
        return Items::fromString($answer, ['pointer' => $pointers, 'decoder' => new ExtJsonDecoder(true)]);
    }

    /**
     * @param array<mixed> $member
     * @return list<array{float, float}>|int|null a line, the number of a route it is made of, or neither
     */
    private static function part(array $member): array|int|null
    {
        $number = $member['ref'] ?? null;
        if (($member['type'] ?? null) === 'relation') {
            return is_int($number) ? $number : null;
        }
        $line = [];
        foreach (is_array($member['geometry'] ?? null) ? $member['geometry'] : [] as $point) {
            $latitude = is_array($point) ? $point['lat'] ?? null : null;
            $longitude = is_array($point) ? $point['lon'] ?? null : null;
            if (is_numeric($latitude) && is_numeric($longitude)) {
                $line[] = [(float) $latitude, (float) $longitude];
            }
        }

        return $line === [] ? null : SimplerLine::of($line, self::TOLERANCE_METERS);
    }

    /** @param array<mixed> $element */
    private static function route(array $element): ?RouteOnMap
    {
        $tags = is_array($element['tags'] ?? null) ? $element['tags'] : [];
        $text = static fn (string $name): ?string => is_string($tags[$name] ?? null) ? $tags[$name] : null;
        $bounds = is_array($element['bounds'] ?? null) ? $element['bounds'] : [];
        $sides = [];
        foreach (['minlat', 'maxlat', 'minlon', 'maxlon'] as $side) {
            if (is_numeric($bounds[$side] ?? null)) {
                $sides[] = (float) $bounds[$side];
            }
        }
        $number = $element['id'] ?? null;
        $id = is_int($number) ? MapId::from("relation/$number") : null;
        $name = $text('name') ?? $text('ref');
        if (!$id instanceof MapId || $name === null || count($sides) !== 4) {
            return null;
        }

        return new RouteOnMap(
            $id,
            $name,
            $text('ref'),
            $text('route') ?? '',
            $text('from'),
            $text('to'),
            new Area(...$sides),
        );
    }
}
