<?php

declare(strict_types=1);

namespace App\Application\ReadRegions\Component;

use App\Application\ReadRegions\Data\ReadDueRegions;
use App\Application\ReadRegions\Data\RegionsRead;
use App\Domain\Countries;
use App\Domain\Country;
use App\Domain\Region;
use App\Domain\RegionBorder;
use App\Domain\RegionId;
use App\Domain\RegionReading;
use App\Domain\Regions;
use App\Domain\RegionSource;
use App\Domain\SourceUnavailable;
use Psr\Clock\ClockInterface;

/** A country without regions is kept as one region, itself. A country the map does not give keeps what it had. */
final readonly class ReadNextCountry
{
    public function __construct(
        private Countries $countries,
        private Regions $regions,
        private RegionSource $source,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ReadDueRegions $command): RegionsRead
    {
        $now = $this->clock->now();
        $due = array_find(
            $this->regions->readings(),
            static fn (RegionReading $reading): bool => $reading->isDueAt($now),
        );
        $country = $due === null ? null : $this->countries->of($due->country);
        if ($country === null) {
            return new RegionsRead();
        }
        try {
            $regions = $this->source->regionsOf($country->code) ?: [$this->whole($country)];
        } catch (SourceUnavailable $unavailable) {
            $this->regions->failed($country->code, $this->clock->now());

            return new RegionsRead($country->code->asString(), problem: $unavailable->getMessage());
        }
        $this->regions->keep($country->code, $regions, $this->clock->now());

        return new RegionsRead($country->code->asString(), count($regions));
    }

    private function whole(Country $country): RegionBorder
    {
        return new RegionBorder(
            new Region(RegionId::ofWhole($country->code), $country->code, $country->name),
            $this->source->borderOf($country),
        );
    }
}
