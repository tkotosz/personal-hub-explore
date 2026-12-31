<?php

declare(strict_types=1);

namespace App\Application\ShowPeaks\Component;

use App\Application\ExploredSummits;
use App\Application\ShowPeaks\Data\PeaksQuery;
use App\Application\ShowPeaks\Data\ShownPeaks;
use App\Domain\CountryCode;
use App\Domain\PeakKind;
use App\Domain\Peaks;

/**
 * The map has some summits twice, and a visit counts for one of the two only: the other one is left out, as it could
 * never be reached.
 */
final readonly class ReadPeaksOf
{
    public function __construct(private Peaks $peaks, private ExploredSummits $summits)
    {
    }

    public function __invoke(PeaksQuery $query): ShownPeaks
    {
        $country = CountryCode::from($query->country);
        $reached = [];
        foreach ($this->summits->all() as $summit) {
            if ($summit->isReached()) {
                $reached[$summit->peak->id->asString()] = $summit->peak;
            }
        }
        $peaks = [];
        foreach ($country instanceof CountryCode ? $this->peaks->in($country) : [] as $peak) {
            $isReached = isset($reached[$peak->id->asString()]);
            if ($peak->kind === PeakKind::Peak && ($isReached || !array_any($reached, $peak->isSameSummitAs(...)))) {
                $peaks[] = [$peak, $isReached];
            }
        }

        return new ShownPeaks($peaks);
    }
}
