<?php

declare(strict_types=1);

namespace App\Infrastructure\OpenStreetMap;

use App\Domain\CountryCode;
use App\Domain\MapId;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\PeakSource;
use App\Domain\Position;
use App\Domain\SourceUnavailable;

use function Safe\preg_match;

/**
 * OpenStreetMap's named peaks and passes, a country at a time: `natural=peak` or `volcano`, and for the passes
 * `natural=saddle` or `mountain_pass=yes`.
 */
final readonly class OverpassPeaks implements PeakSource
{
    private const string WANTED = 'area["ISO3166-1"="%s"][admin_level=2]->.c;('
        . 'node(area.c)[natural=peak][name];node(area.c)[natural=volcano][name];'
        . 'node(area.c)[natural=saddle][name];node(area.c)[mountain_pass=yes][name];);out;';
    private const array PEAKS = ['peak', 'volcano'];
    /** The height as people write it: `437`, `437.6`, `437 m`. Anything else is not known. */
    private const string METERS = '/^\s*(-?\d{1,4}(?:[.,]\d{1,2})?)\s*m?\s*$/';

    public function __construct(private Overpass $map)
    {
    }

    public function peaksOf(CountryCode $country): array
    {
        $peaks = [];
        foreach ($this->map->elements(sprintf(self::WANTED, $country->asString())) as $element) {
            $peak = self::peak($element);
            if ($peak !== null) {
                $peaks[$peak->id->asString()] = $peak;
            }
        }

        return $peaks === []
            ? throw new SourceUnavailable('OpenStreetMap gave no peaks.')
            : array_values($peaks);
    }

    /** @param array<mixed> $element */
    private static function peak(array $element): ?Peak
    {
        $tags = is_array($element['tags'] ?? null) ? $element['tags'] : [];
        $number = $element['id'] ?? null;
        $latitude = $element['lat'] ?? null;
        $longitude = $element['lon'] ?? null;
        $name = $tags['name'] ?? null;
        if (!is_int($number) || !is_string($name) || !is_numeric($latitude) || !is_numeric($longitude)) {
            return null;
        }
        $id = MapId::from("node/$number");
        $position = Position::from((float) $latitude, (float) $longitude);
        if (!$id instanceof MapId || !$position instanceof Position) {
            return null;
        }
        $peak = Peak::from(
            $id,
            in_array($tags['natural'] ?? null, self::PEAKS, true) ? PeakKind::Peak : PeakKind::Pass,
            $name,
            self::meters($tags['ele'] ?? null),
            $position,
        );

        return $peak instanceof Peak ? $peak : null;
    }

    private static function meters(mixed $elevation): ?int
    {
        return is_string($elevation) && preg_match(self::METERS, $elevation, $match) === 1
            ? (int) round((float) str_replace(',', '.', $match[1] ?? ''))
            : null;
    }
}
