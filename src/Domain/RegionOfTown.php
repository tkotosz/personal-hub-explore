<?php

declare(strict_types=1);

namespace App\Domain;

/** Says which region of its country a town is in. */
final readonly class RegionOfTown
{
    /** @var list<array{Area, RegionBorder}> */
    private array $regions;

    /** @param list<RegionBorder> $regions every region of the country */
    public function __construct(array $regions)
    {
        $this->regions = array_map(
            static fn (RegionBorder $border): array => [$border->outline->area(), $border],
            $regions,
        );
    }

    /**
     * The one with its center in it, else the one most of its corners are in. Null: it is in none of them, so it
     * is a neighbor's, which the map gives too when the two countries share a border.
     */
    public function of(TownOnMap $town): ?Region
    {
        $region = $town->center === null ? null : $this->at(...$town->center);
        if ($region !== null) {
            return $region;
        }
        $corners = 0;
        $counts = $regions = [];
        foreach ($town->outline->rings as $ring) {
            for ($i = 1, $count = count($ring); $i < $count; $i += 2) {
                ++$corners;
                $region = $this->at($ring[$i - 1], $ring[$i]);
                if ($region !== null) {
                    $id = $region->id->asString();
                    $regions[$id] = $region;
                    $counts[$id] = ($counts[$id] ?? 0) + 1;
                }
            }
        }
        arsort($counts);

        return array_sum($counts) * 2 > $corners ? $regions[array_key_first($counts)] ?? null : null;
    }

    private function at(float $latitude, float $longitude): ?Region
    {
        foreach ($this->regions as [$area, $border]) {
            if ($area->holds($latitude, $longitude) && $border->outline->holds($latitude, $longitude)) {
                return $border->region;
            }
        }

        return null;
    }
}
