<?php

declare(strict_types=1);

namespace App\Application\SetSpotRoute\Component;

use App\Application\NameCountry;
use App\Application\SetSpotRoute\Data\FoundRoute;
use App\Application\ShownSpot;
use App\Domain\CountryAt;
use App\Domain\NoSuchSpot;
use App\Domain\Spots;

/** The spot moves to the start of its line, and so perhaps to another country. */
final readonly class KeepRoute
{
    public function __construct(private Spots $spots, private CountryAt $countryAt, private NameCountry $show)
    {
    }

    public function __invoke(FoundRoute $found): ShownSpot|NoSuchSpot
    {
        return $this->spots->oneAtATime(fn (): ShownSpot|NoSuchSpot => $this->kept($found));
    }

    private function kept(FoundRoute $found): ShownSpot|NoSuchSpot
    {
        // looking for the route took a while: the spot is read as it is now
        $spot = $this->spots->of($found->spot);
        if ($spot === null) {
            return new NoSuchSpot('id');
        }
        $spot = $spot->withRoute(
            $found->route,
            $this->countryAt->after($spot->country, $found->route->start()),
        );
        $this->spots->put($spot);

        return $this->show->of($spot);
    }
}
