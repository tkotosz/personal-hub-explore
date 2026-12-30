<?php

declare(strict_types=1);

namespace App\Infrastructure\Gpx;

use XMLReader;

/** The lines in a GPX file: its tracks, each part of one a line; when it has none, its planned routes. */
final class GpxLines
{
    /** As many as a route may have, and one more, so that it is seen to have too many. */
    private const int MOST_POINTS = 200_001;
    private const array LINES = ['trkseg', 'rte'];

    private function __construct()
    {
    }

    /** @return list<list<array{float, float}>> latitudes and longitudes, in degrees; none when it is no GPX file */
    public static function of(string $file): array
    {
        $isQuiet = libxml_use_internal_errors(true);
        try {
            if ($file === '') {
                return [];
            }
            // entities are not replaced and nothing is loaded from elsewhere
            $reader = XMLReader::fromString($file, null, LIBXML_NONET | LIBXML_COMPACT);
            /** @var array<string, list<list<array{float, float}>>> $lines */
            $lines = ['trkpt' => [], 'rtept' => []];
            $points = 0;
            while ($reader->read() && $points < self::MOST_POINTS) {
                $name = $reader->localName;
                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }
                if (in_array($name, self::LINES, true)) {
                    $lines[$name === 'rte' ? 'rtept' : 'trkpt'][] = [];
                    continue;
                }
                $latitude = $reader->getAttribute('lat');
                $longitude = $reader->getAttribute('lon');
                $line = array_key_last($lines[$name] ?? []);
                if ($line !== null && is_numeric($latitude) && is_numeric($longitude)) {
                    $lines[$name][$line][] = [(float) $latitude, (float) $longitude];
                    $points++;
                }
            }

            return array_any($lines['trkpt'], static fn (array $line): bool => count($line) > 1)
                ? $lines['trkpt']
                : $lines['rtept'];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($isQuiet);
        }
    }
}
