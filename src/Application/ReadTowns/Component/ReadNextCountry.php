<?php

declare(strict_types=1);

namespace App\Application\ReadTowns\Component;

use App\Application\ReadTowns\Data\ReadDueTowns;
use App\Application\ReadTowns\Data\TownsRead;
use App\Domain\CountryCode;
use App\Domain\RegionOfTown;
use App\Domain\Regions;
use App\Domain\SourceUnavailable;
use App\Domain\Town;
use App\Domain\TownBorder;
use App\Domain\TownReading;
use App\Domain\TownReadings;
use App\Domain\Towns;
use App\Domain\TownSource;
use Psr\Clock\ClockInterface;

/** Each town is put in its region as it comes. A country the map does not give keeps what it had. */
final readonly class ReadNextCountry
{
    public function __construct(
        private TownReadings $readings,
        private Regions $regions,
        private Towns $towns,
        private TownSource $source,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ReadDueTowns $command): TownsRead
    {
        $now = $this->clock->now();
        $country = array_find(
            $this->readings->all(),
            static fn (TownReading $reading): bool => $reading->isDueAt($now),
        )?->country;
        if ($country === null) {
            return new TownsRead();
        }
        try {
            $count = $this->towns->keep($country, $this->read($country), $now);
        } catch (SourceUnavailable $unavailable) {
            $this->towns->failed($country, $this->clock->now());

            return new TownsRead($country->asString(), problem: $unavailable->getMessage());
        }

        return new TownsRead($country->asString(), $count);
    }

    /** @return iterable<TownBorder> */
    private function read(CountryCode $country): iterable
    {
        $regionOf = new RegionOfTown($this->regions->borders($country));
        foreach ($this->source->townsOf($country) as $town) {
            $region = $regionOf->of($town);
            if ($region !== null) {
                yield new TownBorder(new Town($town->id, $region, $town->name), $town->center, $town->outline);
            }
        }
    }
}
