<?php

declare(strict_types=1);

namespace App\Application\DrawBorders\Component;

use App\Application\DrawBorders\Data\BordersToDraw;
use App\Application\DrawBorders\Data\DrawnBorders;
use App\Domain\Countries;
use App\Domain\Country;
use App\Domain\CountryCode;
use App\Domain\PlaceId;
use App\Domain\Regions;
use App\Domain\Towns;

final readonly class ReadBorders
{
    public function __construct(private Countries $countries, private Regions $regions, private Towns $towns)
    {
    }

    public function __invoke(BordersToDraw $query): DrawnBorders
    {
        $country = $this->country($query->country ?? $query->regionsOf ?? '');

        return new DrawnBorders(match (true) {
            $query->towns !== [] => $this->towns->shapes(self::ids($query->towns)),
            $query->regions !== [] => $this->regions->shapes(self::ids($query->regions)),
            $country === null => [],
            $query->regionsOf !== null => $this->regions->shapesIn($country->code),
            default => [$country->code->asString() => $country->outline->encoded()],
        });
    }

    /**
     * @param list<string> $ids
     * @return list<PlaceId> those that can be one
     */
    private static function ids(array $ids): array
    {
        return array_values(array_filter(
            array_map(PlaceId::from(...), $ids),
            static fn (mixed $id): bool => $id instanceof PlaceId,
        ));
    }

    private function country(string $code): ?Country
    {
        $code = CountryCode::from($code);

        return $code instanceof CountryCode ? $this->countries->of($code) : null;
    }
}
