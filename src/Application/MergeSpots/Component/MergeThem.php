<?php

declare(strict_types=1);

namespace App\Application\MergeSpots\Component;

use App\Application\FindSpot;
use App\Application\MergeSpots\Data\SpotsToMerge;
use App\Application\NameCountry;
use App\Application\ShownSpot;
use App\Domain\InvalidValue;
use App\Domain\NoSuchSpot;
use App\Domain\Spots;

final readonly class MergeThem
{
    public function __construct(private FindSpot $find, private Spots $spots, private NameCountry $show)
    {
    }

    public function __invoke(SpotsToMerge $command): ShownSpot|InvalidValue|NoSuchSpot
    {
        return $this->spots->oneAtATime(fn (): ShownSpot|InvalidValue|NoSuchSpot => $this->merged($command));
    }

    private function merged(SpotsToMerge $command): ShownSpot|InvalidValue|NoSuchSpot
    {
        $keep = $this->find->by($command->keep, 'keep');
        if ($keep instanceof NoSuchSpot) {
            return $keep;
        }
        $merge = $this->find->by($command->merge, 'merge');
        if ($merge instanceof NoSuchSpot) {
            return $merge;
        }
        if ($keep->id->equals($merge->id)) {
            return new InvalidValue('merge', 'INVALID', 'These are the same spot.');
        }
        $merged = $keep->mergedWith($merge);
        $this->spots->putInPlaceOf($merged, $merge->id);

        return $this->show->of($merged);
    }
}
