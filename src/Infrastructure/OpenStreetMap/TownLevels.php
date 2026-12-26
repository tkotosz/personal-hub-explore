<?php

declare(strict_types=1);

namespace App\Infrastructure\OpenStreetMap;

use App\Domain\CountryCode;

/**
 * Which borders of OpenStreetMap are a country's towns: the places with a local government of their own. Which
 * level (`admin_level`) those have differs by country.
 *
 * The table has the countries of Europe where one level has them all. Beside each is how many the map had in
 * December 2026, which is within three percent of the official number. Another country's towns are its borders of
 * level 8: right for many, not checked.
 */
final class TownLevels
{
    private const int LEVEL_MOSTLY = 8;

    private const array LEVEL = [
        'AD' => 7, // 7
        'AL' => 7, // 61
        'BE' => 8, // 565
        'BG' => 5, // 265
        'CH' => 8, // 2,121
        'CZ' => 8, // 6,257
        'DK' => 7, // 98
        'EE' => 7, // 78
        'ES' => 8, // 8,261
        'FI' => 8, // 308
        'FR' => 8, // 34,955
        'GR' => 7, // 332
        'HU' => 8, // 3,155
        'IS' => 6, // 61
        'IT' => 8, // 7,896
        'LI' => 8, // 11
        'LT' => 5, // 60
        'LU' => 8, // 100
        'LV' => 5, // 42
        'ME' => 6, // 25
        'MK' => 7, // 80
        'MT' => 8, // 68
        'NL' => 8, // 350
        'NO' => 7, // 366
        'PL' => 7, // 2,480
        'PT' => 7, // 308
        'RO' => 8, // 3,178
        'SE' => 7, // 290
        'SI' => 8, // 212
        'SM' => 8, // 9
        'TR' => 6, // 975
        'UA' => 7, // 1,469
        'XK' => 6, // 39
    ];

    /** Where the towns have more than one level: a city that is a region or a district too has that one's. */
    private const array MARKED = [
        // the code of the municipality
        'AT' => '[admin_level~"^[468]$"]["ref:at:gkz"~"^[0-9]{5}$"]',
        'DE' => '["de:amtlicher_gemeindeschluessel"~"^[0-9]{8}$"]',
        // the capital has level 4
        'HR' => '[admin_level~"^[467]$"][name~"^(Grad|Općina) | općina$"]',
        // its cities have level 7, as the towns of its neighbors; the districts of a city are another word
        'RS' => '[admin_level~"^[78]$"][name~"^(Град|Општина) "]', // 145
        // the two largest cities have level 5
        'SK' => '[admin_level~"^[58]$"]', // 2,890
    ];

    /**
     * What some countries write beside the name: "Town of …", "… Municipality". The last word is on the map with
     * the Greek letter for its M too.
     */
    public const string TITLE
        = '/^(Grad|Općina|gmina|City of|Municipality of) (?=\S)|(?<=\S) [M\x{039C}]unicipality$/u';

    private function __construct()
    {
    }

    /** The borders of a country's towns in Overpass's language. */
    public static function wanted(CountryCode $country): string
    {
        return sprintf(
            '%srel(area.c)[boundary=administrative][name]%s;',
            self::area($country),
            self::MARKED[$country->asString()]
                ?? sprintf('[admin_level=%d]', self::LEVEL[$country->asString()] ?? self::LEVEL_MOSTLY),
        );
    }

    /** Its settlements. */
    public static function places(): string
    {
        return sprintf('node(area.c)[name][place~"^(%s)$"];', implode('|', MapPlace::KINDS));
    }

    private static function area(CountryCode $country): string
    {
        return sprintf('area["ISO3166-1"="%s"][admin_level=2]->.c;', $country->asString());
    }
}
