<?php

declare(strict_types=1);

namespace App\Infrastructure\OpenStreetMap;

use App\Domain\CountryCode;

/**
 * Which borders of OpenStreetMap are a country's regions: its counties, provinces, departments or states. A
 * border has a level (`admin_level`), and which level the regions have differs by country. Most have a code in
 * ISO 3166-2 too (`FR-01`), which keeps out the ones of the neighbors.
 *
 * The table has every country of Europe, each checked against the official number of its regions, which stands
 * beside it. Another country's regions are its borders of level 4 with such a code: right for most, not checked.
 */
final class RegionLevels
{
    private const int LEVEL_MOSTLY = 4;

    private const array LEVEL = [
        'AD' => 7, // 7 parishes
        'AL' => 6, // 12 counties
        'AT' => 4, // 9 states
        'BA' => 4, // 2 entities and a district
        'BE' => 6, // 10 provinces and Brussels
        'BG' => 4, // 28 provinces
        'BY' => 4, // 6 regions and Minsk
        'CH' => 4, // 26 cantons
        'CY' => 5, // 6 districts
        'CZ' => 4, // 14 regions
        'DE' => 4, // 16 states
        'DK' => 4, // 5 regions
        'EE' => 6, // 15 counties
        'ES' => 6, // 50 provinces, Ceuta and Melilla
        'FI' => 4, // 19 regions
        'FR' => 6, // 101 departments and the metropolis of Lyon
        'GB' => 4, // 4 nations
        'GR' => 5, // 13 regions
        'HR' => 4, // 20 counties and Zagreb
        'HU' => 6, // 19 counties and Budapest
        'IE' => 6, // 26 counties
        'IS' => 5, // 8 regions
        'IT' => 6, // 109 provinces and the Aosta Valley
        'LI' => 8, // 11 municipalities
        'LT' => 4, // 10 counties
        'LU' => 6, // 12 cantons
        'LV' => 5, // 42 municipalities
        'MD' => 4, // 37 districts, municipalities and autonomous units
        'ME' => 6, // 25 municipalities
        'MK' => 7, // 80 municipalities
        'MT' => 8, // 68 local councils
        'NL' => 4, // 12 provinces
        'NO' => 4, // 15 counties and Svalbard
        'PL' => 4, // 16 voivodeships
        'PT' => 6, // 18 districts, the Azores and Madeira
        'RO' => 4, // 41 counties and Bucharest
        'RS' => 6, // 24 districts and Belgrade
        'RU' => 4, // 83 federal subjects
        'SE' => 4, // 21 counties
        'SK' => 4, // 8 regions
        'SM' => 8, // 9 municipalities
        'TR' => 4, // 81 provinces
        'UA' => 4, // 24 regions, Crimea, Kyiv and Sevastopol
    ];

    /** Regions of another level than the others of their country. */
    private const array MORE = [
        'BE' => ['BE-BRU'],
        'ES' => ['ES-CE', 'ES-ML'],
        'FR' => ['FR-972', 'FR-973', 'FR-974'],
        'IT' => ['IT-23'],
        'PT' => ['PT-20', 'PT-30'],
    ];

    /** Regions without a code: 12 statistical regions, 7 districts. */
    private const array WITHOUT_CODE = [
        'SI' => '[boundary=census][admin_level=5]',
        'XK' => '[boundary=administrative][admin_level=5]',
    ];

    /** Too small for regions: each is one, itself. */
    private const array NONE = ['AX', 'FO', 'GG', 'IM', 'JE', 'MC', 'VA'];

    private function __construct()
    {
    }

    /** The regions of a country in Overpass's language; null for one without regions. */
    public static function wanted(CountryCode $country): ?string
    {
        $code = $country->asString();
        if (in_array($code, self::NONE, true)) {
            return null;
        }
        $regions = self::WITHOUT_CODE[$code] ?? sprintf(
            '[boundary=administrative][admin_level=%d]["ISO3166-2"~"^%s-"]',
            self::LEVEL[$code] ?? self::LEVEL_MOSTLY,
            $code,
        );
        $more = isset(self::MORE[$code])
            ? sprintf(
                'rel(area.c)[boundary=administrative][name]["ISO3166-2"~"^(%s)$"];',
                implode('|', self::MORE[$code]),
            )
            : '';

        return sprintf('area["ISO3166-1"="%s"][admin_level=2]->.c;(rel(area.c)[name]%s;%s);', $code, $regions, $more);
    }

    /** The border of a whole country. */
    public static function whole(CountryCode $country): string
    {
        return sprintf('rel[boundary=administrative][name]["ISO3166-1"="%s"];', $country->asString());
    }
}
