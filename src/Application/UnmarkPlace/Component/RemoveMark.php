<?php

declare(strict_types=1);

namespace App\Application\UnmarkPlace\Component;

use App\Application\FindPlace;
use App\Application\UnmarkPlace\Data\PlaceToUnmark;
use App\Application\UnmarkPlace\Data\Unmarked;
use App\Domain\Marks;
use App\Domain\NoSuchPlace;
use App\Domain\Region;

/** A place without a mark stays as it is: that is what was asked for. */
final readonly class RemoveMark
{
    public function __construct(private FindPlace $places, private Marks $marks)
    {
    }

    public function __invoke(PlaceToUnmark $command): Unmarked|NoSuchPlace
    {
        $place = $this->places->by($command->place);
        if ($place instanceof NoSuchPlace) {
            return $place;
        }
        $country = $place instanceof Region ? $place->country : $place;
        $this->marks->remove($country, $place instanceof Region ? $place->id : null);

        return new Unmarked($country);
    }
}
