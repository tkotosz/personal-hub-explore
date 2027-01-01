<?php

declare(strict_types=1);

namespace App\Application\RemoveSpotRoute\Component;

use App\Application\FindSpot;
use App\Application\NameCountry;
use App\Application\RemoveSpotRoute\Data\RouteToRemove;
use App\Application\ShownSpot;
use App\Domain\NoSuchSpot;
use App\Domain\Spots;

final readonly class ForgetRoute
{
    public function __construct(private FindSpot $find, private Spots $spots, private NameCountry $show)
    {
    }

    public function __invoke(RouteToRemove $command): ShownSpot|NoSuchSpot
    {
        return $this->spots->oneAtATime(fn (): ShownSpot|NoSuchSpot => $this->forgotten($command));
    }

    private function forgotten(RouteToRemove $command): ShownSpot|NoSuchSpot
    {
        $spot = $this->find->by($command->id);
        if ($spot instanceof NoSuchSpot) {
            return $spot;
        }
        $spot = $spot->withoutRoute();
        $this->spots->put($spot);

        return $this->show->of($spot);
    }
}
