<?php

declare(strict_types=1);

namespace App\Application\UnmarkPlace\Component;

use App\Application\FindPlace;
use App\Application\SiteLayer;
use App\Application\UnmarkPlace\Data\PlaceToUnmark;
use App\Application\UnmarkPlace\Data\Unmarked;
use App\Domain\Marks;
use App\Domain\NoSuchPlace;

/** A place without a mark stays as it is: that is what was asked for. */
final readonly class RemoveMark
{
    public function __construct(private FindPlace $places, private Marks $marks, private SiteLayer $site)
    {
    }

    public function __invoke(PlaceToUnmark $command): Unmarked|NoSuchPlace
    {
        $place = $this->places->by($command->place);
        if ($place instanceof NoSuchPlace) {
            return $place;
        }
        $this->marks->remove($place);
        $this->site->renew();

        return new Unmarked($place->country);
    }
}
