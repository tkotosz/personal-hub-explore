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
        $known = $reached = [];
        foreach ($this->summits->all() as $summit) {
            $id = $summit->peak->id->asString();
            $known[$id] = $summit->peak;
            $reached[$id] = $summit->isReached();
        }
        $peaks = [];
        foreach ($country instanceof CountryCode ? $this->peaks->in($country) : [] as $peak) {
            $id = $peak->id->asString();
            $isShown = isset($known[$id]) || !array_any($known, $peak->isSameSummitAs(...));
            if ($peak->kind === PeakKind::Peak && $isShown) {
                $peaks[] = [$peak, $reached[$id] ?? false];
            }
        }

        return new ShownPeaks($peaks);
    }
}
