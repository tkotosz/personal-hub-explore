<?php

declare(strict_types=1);

namespace App\Application\MarkPlace\Component;

use App\Application\FindPlace;
use App\Application\MarkPlace\Data\PlaceToMark;
use App\Domain\InvalidValue;
use App\Domain\Mark;
use App\Domain\NoSuchPlace;
use App\Domain\Year;
use Psr\Clock\ClockInterface;

/** The place and the year checked. */
final readonly class CheckMark
{
    public function __construct(private FindPlace $places, private ClockInterface $clock)
    {
    }

    public function __invoke(PlaceToMark $command): Mark|InvalidValue|NoSuchPlace
    {
        $place = $this->places->by($command->place);
        if ($place instanceof NoSuchPlace) {
            return $place;
        }
        if (!$command->been) {
            return Mark::notBeen($place);
        }
        $year = $command->year === null
            ? null
            : Year::from($command->year, (int) $this->clock->now()->format('Y'));

        return $year instanceof InvalidValue ? $year : Mark::been($place, $year);
    }
}
