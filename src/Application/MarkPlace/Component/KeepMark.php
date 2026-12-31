<?php

declare(strict_types=1);

namespace App\Application\MarkPlace\Component;

use App\Application\SiteLayer;
use App\Domain\Mark;
use App\Domain\Marks;
use App\Domain\Regions;

/** Kept; the regions of a country that is new are read soon, so that the owner can say in which they were. */
final readonly class KeepMark
{
    public function __construct(private Marks $marks, private Regions $regions, private SiteLayer $site)
    {
    }

    public function __invoke(Mark $mark): Mark
    {
        $this->marks->put($mark);
        if ($mark->been) {
            $this->regions->want([$mark->place->country]);
        }
        $this->site->renew();

        return $mark;
    }
}
