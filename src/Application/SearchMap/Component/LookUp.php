<?php

declare(strict_types=1);

namespace App\Application\SearchMap\Component;

use App\Application\NameCountry;
use App\Application\SearchMap\Data\MapQuery;
use App\Application\SearchMap\Data\PlaceFound;
use App\Application\SearchMap\Data\PlacesFound;
use App\Domain\CountryCode;
use App\Domain\FoundOnMap;
use App\Domain\InvalidValue;
use App\Domain\MapIsSilent;
use App\Domain\MapSearch;
use App\Domain\SameSpot;
use App\Domain\SourceUnavailable;
use App\Domain\Spot;
use App\Domain\SpotName;
use App\Domain\Spots;

/** The map is asked, and each place it gives compared with the spots there are. */
final readonly class LookUp
{
    private const int LONGEST = 200;

    public function __construct(private MapSearch $map, private Spots $spots, private NameCountry $show)
    {
    }

    public function __invoke(MapQuery $query): PlacesFound|InvalidValue|MapIsSilent
    {
        $words = trim($query->words);
        if ($words === '' || mb_strlen($words) > self::LONGEST) {
            return new InvalidValue('query', 'INVALID', sprintf('Search for 1 to %d characters.', self::LONGEST));
        }
        $country = $query->country === null ? null : CountryCode::from($query->country);
        if ($country instanceof InvalidValue) {
            return new InvalidValue('countryCode', $country->code, $country->message);
        }
        try {
            $found = $this->map->find($words, $country);
        } catch (SourceUnavailable) {
            return new MapIsSilent();
        }
        $spots = $this->spots->all();

        return new PlacesFound(array_map(function (FoundOnMap $place) use ($spots): PlaceFound {
            $spot = self::savedAs($spots, $place);

            return new PlaceFound($place, $spot === null ? null : $this->show->of($spot));
        }, $found));
    }

    /** @param list<Spot> $spots */
    private static function savedAs(array $spots, FoundOnMap $place): ?Spot
    {
        $name = SpotName::from($place->name);

        return SameSpot::byMapId($spots, $place->id)
            ?? ($name instanceof SpotName ? SameSpot::byName($spots, $name, $place->position) : null);
    }
}
