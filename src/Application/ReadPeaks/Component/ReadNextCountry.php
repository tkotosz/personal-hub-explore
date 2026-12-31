<?php

declare(strict_types=1);

namespace App\Application\ReadPeaks\Component;

use App\Application\ReadPeaks\Data\PeaksRead;
use App\Application\ReadPeaks\Data\ReadDuePeaks;
use App\Domain\MapReading;
use App\Domain\MapReadings;
use App\Domain\Peaks;
use App\Domain\PeakSource;
use App\Domain\SourceUnavailable;
use Psr\Clock\ClockInterface;

/**
 * A country the map does not give keeps what it had. So does one with less than half of the peaks it had before: that
 * is a broken answer, not a change on the map.
 */
final readonly class ReadNextCountry
{
    public function __construct(
        private MapReadings $readings,
        private Peaks $peaks,
        private PeakSource $source,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ReadDuePeaks $command): PeaksRead
    {
        $now = $this->clock->now();
        $country = array_find(
            $this->readings->peaks(),
            static fn (MapReading $reading): bool => $reading->isDueAt($now),
        )?->country;
        if ($country === null) {
            return new PeaksRead();
        }
        try {
            $peaks = $this->source->peaksOf($country);
            if (count($peaks) * 2 < $this->peaks->countOf($country)) {
                throw new SourceUnavailable('OpenStreetMap gave less than half of the peaks it gave before.');
            }
        } catch (SourceUnavailable $unavailable) {
            $this->peaks->failed($country, $this->clock->now());

            return new PeaksRead($country->asString(), problem: $unavailable->getMessage());
        }
        $this->peaks->keep($country, $peaks, $now);

        return new PeaksRead($country->asString(), count($peaks));
    }
}
