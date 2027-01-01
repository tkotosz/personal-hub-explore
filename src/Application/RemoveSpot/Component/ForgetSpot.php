<?php

declare(strict_types=1);

namespace App\Application\RemoveSpot\Component;

use App\Application\FindSpot;
use App\Application\RemoveSpot\Data\RemovedSpot;
use App\Application\RemoveSpot\Data\SpotToRemove;
use App\Domain\NoSuchSpot;
use App\Domain\Spots;

final readonly class ForgetSpot
{
    public function __construct(private FindSpot $find, private Spots $spots)
    {
    }

    public function __invoke(SpotToRemove $command): RemovedSpot|NoSuchSpot
    {
        return $this->spots->oneAtATime(fn (): RemovedSpot|NoSuchSpot => $this->removed($command));
    }

    private function removed(SpotToRemove $command): RemovedSpot|NoSuchSpot
    {
        $spot = $this->find->by($command->id);
        if ($spot instanceof NoSuchSpot) {
            return $spot;
        }
        $this->spots->remove($spot->id);

        return new RemovedSpot($spot->id);
    }
}
